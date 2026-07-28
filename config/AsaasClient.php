<?php
/**
 * AsaasClient — Integração simplificada com Asaas API v3
 * Cobre: Clientes e Assinaturas (PIX, Boleto, Cartão de Crédito)
 *
 * Uso básico:
 *   $asaas = new AsaasClient($pdo, 'SEU_TOKEN_AQUI');
 *
 *   // Criar cliente
 *   $cliente = $asaas->criarCliente(['name'=>'João', 'email'=>'joao@email.com', 'cpfCnpj'=>'12345678901']);
 *
 *   // Criar assinatura
 *   $ass = $asaas->criarAssinatura([
 *       'customer'    => $cliente['id'],  // ID Asaas do cliente
 *       'billingType' => 'PIX',           // PIX | BOLETO | CREDIT_CARD
 *       'value'       => 99.90,
 *       'nextDueDate' => '2025-06-01',
 *       'cycle'       => 'MONTHLY',       // WEEKLY | BIWEEKLY | MONTHLY | QUARTERLY | SEMIANNUALLY | YEARLY
 *   ]);
 */
class AsaasClient
{
    private PDO    $pdo;
    private string $token;
    private string $baseUrl;

    public function __construct(PDO $pdo, string $token, bool $sandbox = false)
    {
        $this->pdo     = $pdo;
        $this->token   = $token;
        $this->baseUrl = $sandbox
            ? 'https://sandbox.asaas.com/api/v3'
            : 'https://api.asaas.com/v3';
    }

    // =========================================================================
    // CLIENTES
    // =========================================================================

    /**
     * Cria cliente no Asaas e salva no banco local.
     * Campos obrigatórios: name, email, cpfCnpj
     * Campos opcionais: phone, address, addressNumber, complement,
     *                   province, postalCode, city, state, observations
     */
    public function criarCliente(array $dados): array
    {
        $this->validar($dados, ['name', 'email', 'cpfCnpj']);

        $resultado = $this->request('POST', '/customers', $dados);

        $this->pdo->prepare("
            INSERT INTO clientes
                (asaas_id, name, email, cpfCnpj, phone, address, addressNumber,
                 complement, province, postalCode, city, state, observations)
            VALUES
                (:asaas_id, :name, :email, :cpfCnpj, :phone, :address, :addressNumber,
                 :complement, :province, :postalCode, :city, :state, :observations)
        ")->execute([
            ':asaas_id'      => $resultado['id'],
            ':name'          => $dados['name'],
            ':email'         => $dados['email'],
            ':cpfCnpj'       => $dados['cpfCnpj'],
            ':phone'         => $dados['phone']          ?? null,
            ':address'       => $dados['address']        ?? null,
            ':addressNumber' => $dados['addressNumber']  ?? null,
            ':complement'    => $dados['complement']     ?? null,
            ':province'      => $dados['province']       ?? null,
            ':postalCode'    => $dados['postalCode']     ?? null,
            ':city'          => $dados['city']           ?? null,
            ':state'         => $dados['state']          ?? null,
            ':observations'  => $dados['observations']   ?? null,
        ]);

        return $resultado;
    }

    /**
     * Atualiza cliente no Asaas e no banco local.
     * $id pode ser o ID local (int) ou o asaas_id (string "cus_...")
     */
    public function atualizarCliente(int|string $id, array $dados): array
    {
        $asaasId = $this->resolverAsaasIdCliente($id);

        $resultado = $this->request('PUT', "/customers/{$asaasId}", $dados);

        // Monta SET dinâmico apenas com campos enviados
        $campos = ['name','email','cpfCnpj','phone','address','addressNumber',
                   'complement','province','postalCode','city','state','observations'];
        $sets = [];
        $params = [];
        foreach ($campos as $campo) {
            if (array_key_exists($campo, $dados)) {
                $sets[]           = "{$campo} = :{$campo}";
                $params[":{$campo}"] = $dados[$campo];
            }
        }

        if ($sets) {
            $params[':asaas_id'] = $asaasId;
            $this->pdo->prepare(
                "UPDATE clientes SET " . implode(', ', $sets) . " WHERE asaas_id = :asaas_id"
            )->execute($params);
        }

        return $resultado;
    }

    /**
     * Busca cliente direto na API Asaas por ID Asaas.
     */
    public function buscarCliente(string $asaasId): array
    {
        return $this->request('GET', "/customers/{$asaasId}");
    }

    /**
     * Pesquisa clientes na API Asaas.
     * Filtros disponíveis: name, email, cpfCnpj, offset, limit
     */
    public function pesquisarClientes(array $filtros = []): array
    {
        $filtros['limit'] = $filtros['limit'] ?? 10;
        return $this->request('GET', '/customers', $filtros);
    }

    /**
     * Remove cliente no Asaas e no banco local.
     */
    public function deletarCliente(int|string $id): bool
    {
        $asaasId = $this->resolverAsaasIdCliente($id);
        $this->request('DELETE', "/customers/{$asaasId}");
        $this->pdo->prepare("DELETE FROM clientes WHERE asaas_id = ?")->execute([$asaasId]);
        return true;
    }

    // =========================================================================
    // ASSINATURAS
    // =========================================================================

    /**
     * Cria assinatura no Asaas e salva no banco local.
     *
     * Campos obrigatórios:
     *   customer    => ID Asaas do cliente (ex: "cus_abc123")
     *   billingType => PIX | BOLETO | CREDIT_CARD
     *   value       => valor decimal (ex: 99.90)
     *   nextDueDate => data da primeira cobrança (ex: "2025-06-01")
     *   cycle       => WEEKLY | BIWEEKLY | MONTHLY | QUARTERLY | SEMIANNUALLY | YEARLY
     *
     * Campos opcionais:
     *   description, endDate, externalReference, maxPayments,
     *   fine (% multa 0-20), interest (% juros 0-20),
     *   creditCardToken (para CREDIT_CARD com token salvo)
     */
    public function criarAssinatura(array $dados): array
    {
        $this->validar($dados, ['customer', 'billingType', 'value', 'nextDueDate', 'cycle']);

        $payload = [
            'customer'    => $dados['customer'],
            'billingType' => $dados['billingType'],
            'value'       => (float) $dados['value'],
            'nextDueDate' => $dados['nextDueDate'],
            'cycle'       => $dados['cycle'],
        ];

        // Opcionais simples
        foreach (['description', 'endDate', 'externalReference'] as $campo) {
            if (!empty($dados[$campo])) {
                $payload[$campo] = $dados[$campo];
            }
        }
        if (!empty($dados['maxPayments']) && is_numeric($dados['maxPayments'])) {
            $payload['maxPayments'] = (int) $dados['maxPayments'];
        }

        // Multa e juros (formato API v3: objeto com 'value')
        foreach (['fine', 'interest'] as $campo) {
            if (isset($dados[$campo]) && is_numeric($dados[$campo])) {
                $pct = (float) $dados[$campo];
                if ($pct >= 0 && $pct <= 20) {
                    $payload[$campo] = ['value' => $pct];
                }
            }
        }

        // Cartão com token salvo
        if ($dados['billingType'] === 'CREDIT_CARD' && !empty($dados['creditCardToken'])) {
            $payload['creditCardToken'] = $dados['creditCardToken'];
        }

        $resultado = $this->request('POST', '/subscriptions', $payload);

        // Busca dados do cliente para salvar localmente
        $cliente = $this->buscarCliente($dados['customer']);

        $this->pdo->prepare("
            INSERT INTO assinaturas
                (asaas_id, cliente_id, cliente_nome, cliente_email, cliente_cpfCnpj,
                 valor, ciclo, forma_pagamento, data_inicio, data_fim, max_pagamentos,
                 descricao, referencia_externa, status, data_criacao)
            VALUES
                (:asaas_id, :cliente_id, :cliente_nome, :cliente_email, :cliente_cpfCnpj,
                 :valor, :ciclo, :forma_pagamento, :data_inicio, :data_fim, :max_pagamentos,
                 :descricao, :referencia_externa, :status, NOW())
        ")->execute([
            ':asaas_id'          => $resultado['id'],
            ':cliente_id'        => $cliente['id'],
            ':cliente_nome'      => $cliente['name'],
            ':cliente_email'     => $cliente['email'],
            ':cliente_cpfCnpj'   => $cliente['cpfCnpj'],
            ':valor'             => $resultado['value'],
            ':ciclo'             => $resultado['cycle'],
            ':forma_pagamento'   => $resultado['billingType'],
            ':data_inicio'       => $resultado['nextDueDate'],
            ':data_fim'          => $resultado['endDate']           ?? null,
            ':max_pagamentos'    => $resultado['maxPayments']       ?? null,
            ':descricao'         => $resultado['description']       ?? null,
            ':referencia_externa'=> $resultado['externalReference'] ?? null,
            ':status'            => $resultado['status'],
        ]);

        return $resultado;
    }

    /**
     * Busca assinatura: sincroniza status/nextDueDate com a API e retorna dados.
     * $id pode ser ID local (int) ou asaas_id (string "sub_...")
     */
    public function buscarAssinatura(int|string $id): array
    {
        [$localId, $asaasId] = $this->resolverAssinatura($id);

        $apiData = $this->request('GET', "/subscriptions/{$asaasId}");

        // Sincroniza status e próxima cobrança no banco local
        $this->pdo->prepare("
            UPDATE assinaturas
            SET status = :status,
                proxima_cobranca_data = :prox,
                data_atualizacao = NOW()
            WHERE id = :id
        ")->execute([
            ':status' => $apiData['status'],
            ':prox'   => $apiData['nextDueDate'] ?? null,
            ':id'     => $localId,
        ]);

        return $apiData;
    }

    /**
     * Atualiza campos da assinatura no Asaas e no banco local.
     * Campos editáveis: billingType, value, nextDueDate, cycle, status,
     *                   description, externalReference, endDate
     */
    public function atualizarAssinatura(int|string $id, array $dados): array
    {
        [$localId, $asaasId] = $this->resolverAssinatura($id);

        $resultado = $this->request('PUT', "/subscriptions/{$asaasId}", $dados);

        $mapa = [
            'billingType'       => 'forma_pagamento',
            'value'             => 'valor',
            'nextDueDate'       => 'proxima_cobranca_data',
            'cycle'             => 'ciclo',
            'status'            => 'status',
            'description'       => 'descricao',
            'externalReference' => 'referencia_externa',
            'endDate'           => 'data_fim',
        ];

        $sets   = ['data_atualizacao = NOW()'];
        $params = [':id' => $localId];

        foreach ($mapa as $apiCampo => $dbCampo) {
            if (array_key_exists($apiCampo, $dados)) {
                $sets[]                = "{$dbCampo} = :{$dbCampo}";
                $params[":{$dbCampo}"] = $dados[$apiCampo];
            }
        }

        $this->pdo->prepare(
            "UPDATE assinaturas SET " . implode(', ', $sets) . " WHERE id = :id"
        )->execute($params);

        return $resultado;
    }

    /**
     * Cancela assinatura no Asaas e atualiza status no banco local.
     */
    public function cancelarAssinatura(int|string $id): bool
    {
        [$localId, $asaasId] = $this->resolverAssinatura($id);

        $this->request('DELETE', "/subscriptions/{$asaasId}");

        $this->pdo->prepare("
            UPDATE assinaturas
            SET status = 'CANCELLED', data_atualizacao = NOW()
            WHERE id = :id
        ")->execute([':id' => $localId]);

        return true;
    }

    /**
     * Lista cobranças de uma assinatura.
     * $id pode ser ID local ou asaas_id.
     */
    public function cobrancastDaAssinatura(int|string $id, int $limit = 10, int $offset = 0): array
    {
        [, $asaasId] = $this->resolverAssinatura($id);
        return $this->request('GET', "/subscriptions/{$asaasId}/payments", [
            'limit'  => $limit,
            'offset' => $offset,
        ]);
    }

    // =========================================================================
    // INTERNOS
    // =========================================================================

    /**
     * Faz uma requisição HTTP para a API Asaas.
     * Lança RuntimeException em caso de erro (HTTP 4xx/5xx ou erro cURL).
     */
    private function request(string $method, string $endpoint, array $dados = []): array
    {
        $url = $this->baseUrl . $endpoint;

        if ($method === 'GET' && $dados) {
            $url .= '?' . http_build_query($dados);
        }

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => [
                'accept: application/json',
                'content-type: application/json',
                'access_token: ' . $this->token,
                'User-Agent: AsaasClient/2.0',
            ],
        ]);

        if (in_array($method, ['POST', 'PUT']) && $dados) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($dados));
        }

        $response  = curl_exec($curl);
        $httpCode  = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlError = curl_error($curl);
        curl_close($curl);

        if ($curlError) {
            throw new RuntimeException("Erro cURL: {$curlError}");
        }

        // DELETE sem corpo (204) é sucesso
        if ($method === 'DELETE' && $httpCode === 204) {
            return ['deleted' => true];
        }

        $json = json_decode($response, true);

        if ($httpCode >= 400) {
            $msg = $json['errors'][0]['description']
                ?? $json['message']
                ?? "Erro HTTP {$httpCode}";
            throw new RuntimeException($msg, $httpCode);
        }

        return $json ?? [];
    }

    /** Retorna [localId, asaasId] para uma assinatura */
    private function resolverAssinatura(int|string $id): array
    {
        $campo = is_int($id) ? 'id' : 'asaas_id';
        $stmt  = $this->pdo->prepare("SELECT id, asaas_id FROM assinaturas WHERE {$campo} = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!$row) {
            throw new RuntimeException("Assinatura não encontrada: {$id}");
        }

        return [(int) $row['id'], $row['asaas_id']];
    }

    /** Retorna asaas_id de um cliente a partir do ID local ou do próprio asaas_id */
    private function resolverAsaasIdCliente(int|string $id): string
    {
        if (is_string($id) && str_starts_with($id, 'cus_')) {
            return $id;
        }
        $stmt = $this->pdo->prepare("SELECT asaas_id FROM clientes WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!$row) {
            throw new RuntimeException("Cliente não encontrado: {$id}");
        }

        return $row['asaas_id'];
    }

    /** Valida campos obrigatórios, lança InvalidArgumentException se faltar algum */
    private function validar(array $dados, array $obrigatorios): void
    {
        $faltando = array_filter($obrigatorios, fn($c) => empty($dados[$c]));
        if ($faltando) {
            throw new InvalidArgumentException(
                "Campos obrigatórios ausentes: " . implode(', ', $faltando)
            );
        }
    }
}
