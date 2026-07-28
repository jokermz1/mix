<?php
/**
 * config/AsaasService.php
 * Camada de serviço Asaas para o sistema ADV.
 * SEMPRE lê token e ambiente diretamente do banco via getAsaasConfig().
 */

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/asaas.php';

class AsaasService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    // ── Helpers internos de URL e token ──────────────────────────────────────

    private function getToken(): string
    {
        $t = getAsaasConfig('asaas_token', '');
        if ($t === '') {
            throw new RuntimeException('Token Asaas não configurado. Acesse Configurações → Gateway Asaas.');
        }
        return $t;
    }

    private function isSandbox(): bool
    {
        return getAsaasConfig('asaas_sandbox', '1') === '1';
    }

    private function baseUrl(): string
    {
        return $this->isSandbox()
            ? 'https://sandbox.asaas.com/api/v3'
            : 'https://api.asaas.com/v3';
    }

    // =========================================================================
    // HTTP
    // =========================================================================

    public function chamarApiAsaas(string $method, string $endpoint, array $dados = []): array
    {
        $token = $this->getToken();
        $url   = $this->baseUrl() . $endpoint;

        if ($method === 'GET' && $dados) {
            $url .= '?' . http_build_query($dados);
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'accept: application/json',
                'access_token: ' . $token,
                'User-Agent: AdvSystem/1.0',
            ],
        ]);

        if (in_array($method, ['POST', 'PUT']) && $dados) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($dados));
        }

        $resp     = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            throw new RuntimeException("Erro cURL: $curlErr");
        }

        if ($method === 'DELETE' && $httpCode === 204) {
            return ['deleted' => true];
        }

        $json = json_decode($resp, true) ?? [];

        if ($httpCode >= 400) {
            $msg = $json['errors'][0]['description'] ?? $json['message'] ?? "HTTP $httpCode";
            throw new RuntimeException($msg, $httpCode);
        }

        return $json;
    }

    // =========================================================================
    // CLIENTES
    // =========================================================================

    public function garantirClienteAsaas(int $usuario_id): string
    {
        $stmt = $this->db->prepare(
            "SELECT asaas_customer_id, nome, email, cpf_cnpj, telefone FROM usuarios WHERE id = ?"
        );
        $stmt->execute([$usuario_id]);
        $u = $stmt->fetch();

        if (!$u) throw new RuntimeException("Usuário não encontrado: $usuario_id");

        if (!empty($u['asaas_customer_id'])) {
            return $u['asaas_customer_id'];
        }

        $cpfCnpj = preg_replace('/\D/', '', $u['cpf_cnpj'] ?? '');
        if (strlen($cpfCnpj) < 11) {
            $cpfCnpj = '00000000000'; // placeholder se não tiver CPF
        }

        $resultado = $this->chamarApiAsaas('POST', '/customers', [
            'name'     => $u['nome'],
            'email'    => $u['email'],
            'cpfCnpj'  => $cpfCnpj,
            'phone'    => $u['telefone'] ?? null,
        ]);

        $this->db->prepare(
            "UPDATE usuarios SET asaas_customer_id = ? WHERE id = ?"
        )->execute([$resultado['id'], $usuario_id]);

        return $resultado['id'];
    }

    /**
     * Cria cliente Asaas a partir de dados externos (sem usuario_id local).
     * Usado no fluxo de contratação pela landing page.
     */
    public function criarClienteExterno(array $dados): array
    {
        // dados: name, email, cpfCnpj, phone (opcional)
        return $this->chamarApiAsaas('POST', '/customers', [
            'name'    => $dados['name'],
            'email'   => $dados['email'],
            'cpfCnpj' => preg_replace('/\D/', '', $dados['cpfCnpj']),
            'phone'   => $dados['phone'] ?? null,
        ]);
    }

    // =========================================================================
    // ASSINATURAS
    // =========================================================================

    public function criarAssinatura(
        int    $usuario_id,
        int    $plano_id,
        string $billingType = 'PIX',
        string $ciclo       = 'MONTHLY',
        string $nextDueDate = '',
        bool   $anual       = false
    ): array {
        $stmt = $this->db->prepare("SELECT * FROM planos WHERE id = ? AND ativo = 1");
        $stmt->execute([$plano_id]);
        $plano = $stmt->fetch();
        if (!$plano) throw new RuntimeException("Plano não encontrado ou inativo.");

        $valor = ($anual && $plano['valor_anual'] > 0)
            ? (float)$plano['valor_anual']
            : (float)$plano['valor_mensal'];
        $ciclo = ($anual && $plano['valor_anual'] > 0) ? 'YEARLY' : 'MONTHLY';

        if (!$nextDueDate) {
            $nextDueDate = date('Y-m-d', strtotime('+1 day'));
        }

        $asaasCustomerId = $this->garantirClienteAsaas($usuario_id);
        $this->cancelarAssinaturaAtiva($usuario_id);

        $resultado = $this->chamarApiAsaas('POST', '/subscriptions', [
            'customer'          => $asaasCustomerId,
            'billingType'       => $billingType,
            'value'             => $valor,
            'nextDueDate'       => $nextDueDate,
            'cycle'             => $ciclo,
            'description'       => "Plano {$plano['nome']} - Sistema do Advogado",
            'externalReference' => "usuario_{$usuario_id}_plano_{$plano_id}",
        ]);

        $this->db->prepare(
            "UPDATE assinaturas SET status = 'cancelada', updated_at = NOW()
             WHERE usuario_id = ? AND status IN ('trial','ativa','pendente')"
        )->execute([$usuario_id]);

        $this->db->prepare("
            INSERT INTO assinaturas
                (usuario_id, plano_id, status, data_inicio, data_vencimento,
                 asaas_id, asaas_customer_id, ciclo, forma_pagamento,
                 proxima_cobranca, invoice_url, created_at, updated_at)
            VALUES
                (:uid, :pid, 'pendente', :di, :dv,
                 :aid, :acid, :ciclo, :fp,
                 :pc, :iu, NOW(), NOW())
        ")->execute([
            ':uid'  => $usuario_id,
            ':pid'  => $plano_id,
            ':di'   => $nextDueDate,
            ':dv'   => $nextDueDate,
            ':aid'  => $resultado['id'],
            ':acid' => $asaasCustomerId,
            ':ciclo'=> $ciclo,
            ':fp'   => $billingType,
            ':pc'   => $resultado['nextDueDate'] ?? $nextDueDate,
            ':iu'   => $resultado['invoiceUrl'] ?? null,
        ]);

        $this->db->prepare(
            "UPDATE usuarios SET plano_atual = ?, ativo = 1, proxima_cobranca = ? WHERE id = ?"
        )->execute([$plano['slug'], $nextDueDate, $usuario_id]);

        return $resultado;
    }

    /**
     * Cria assinatura diretamente com customer_id Asaas (fluxo landing page).
     */
    public function criarAssinaturaExterna(
        string $asaasCustomerId,
        int    $plano_id,
        string $billingType = 'PIX',
        string $ciclo       = 'MONTHLY',
        string $nextDueDate = ''
    ): array {
        $stmt = $this->db->prepare("SELECT * FROM planos WHERE id = ? AND ativo = 1");
        $stmt->execute([$plano_id]);
        $plano = $stmt->fetch();
        if (!$plano) throw new RuntimeException("Plano não encontrado.");

        if (!$nextDueDate) $nextDueDate = date('Y-m-d', strtotime('+1 day'));

        return $this->chamarApiAsaas('POST', '/subscriptions', [
            'customer'    => $asaasCustomerId,
            'billingType' => $billingType,
            'value'       => (float)$plano['valor_mensal'],
            'nextDueDate' => $nextDueDate,
            'cycle'       => $ciclo,
            'description' => "Plano {$plano['nome']} - Sistema do Advogado",
        ]);
    }

    public function cancelarAssinaturaAtiva(int $usuario_id): bool
    {
        $stmt = $this->db->prepare(
            "SELECT asaas_id FROM assinaturas
             WHERE usuario_id = ? AND status IN ('ativa','pendente') AND asaas_id IS NOT NULL
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([$usuario_id]);
        $ass = $stmt->fetch();

        if (!$ass) return false;

        try {
            $this->chamarApiAsaas('DELETE', "/subscriptions/{$ass['asaas_id']}");
        } catch (RuntimeException) {}

        $this->db->prepare(
            "UPDATE assinaturas SET status = 'cancelada', updated_at = NOW()
             WHERE usuario_id = ? AND asaas_id = ?"
        )->execute([$usuario_id, $ass['asaas_id']]);

        return true;
    }

    public function cancelarPorId(int $assinatura_id): bool
    {
        $stmt = $this->db->prepare("SELECT asaas_id, usuario_id FROM assinaturas WHERE id = ?");
        $stmt->execute([$assinatura_id]);
        $ass = $stmt->fetch();
        if (!$ass) throw new RuntimeException("Assinatura não encontrada.");

        if ($ass['asaas_id']) {
            try { $this->chamarApiAsaas('DELETE', "/subscriptions/{$ass['asaas_id']}"); }
            catch (RuntimeException) {}
        }

        $this->db->prepare(
            "UPDATE assinaturas SET status = 'cancelada', updated_at = NOW() WHERE id = ?"
        )->execute([$assinatura_id]);

        return true;
    }

    public function reativarAssinatura(int $assinatura_id, string $nextDueDate = ''): array
    {
        $stmt = $this->db->prepare(
            "SELECT a.*, p.slug FROM assinaturas a JOIN planos p ON a.plano_id = p.id WHERE a.id = ?"
        );
        $stmt->execute([$assinatura_id]);
        $ass = $stmt->fetch();
        if (!$ass) throw new RuntimeException("Assinatura não encontrada.");

        if (!$nextDueDate) $nextDueDate = date('Y-m-d', strtotime('+1 day'));

        return $this->criarAssinatura(
            $ass['usuario_id'], $ass['plano_id'],
            $ass['forma_pagamento'] ?? 'PIX',
            $ass['ciclo'] ?? 'MONTHLY',
            $nextDueDate
        );
    }

    public function buscarCobrancas(string $asaas_id, int $limit = 10): array
    {
        return $this->chamarApiAsaas('GET', "/subscriptions/{$asaas_id}/payments", ['limit' => $limit]);
    }

    public function sincronizarStatus(int $assinatura_id): string
    {
        $stmt = $this->db->prepare("SELECT asaas_id, usuario_id, plano_id FROM assinaturas WHERE id = ?");
        $stmt->execute([$assinatura_id]);
        $ass = $stmt->fetch();
        if (!$ass || !$ass['asaas_id']) return 'Assinatura sem ID Asaas.';

        try {
            // 1. Busca dados da assinatura no Asaas
            $apiData     = $this->chamarApiAsaas('GET', "/subscriptions/{$ass['asaas_id']}");
            $asaasStatus = strtoupper($apiData['status'] ?? '');
            $status      = $this->mapearStatus($asaasStatus);

            // 2. Busca pagamentos da assinatura para verificar se há pagamento confirmado
            $pagamentos   = $this->chamarApiAsaas('GET', "/subscriptions/{$ass['asaas_id']}/payments", ['limit' => 10, 'status' => 'CONFIRMED,RECEIVED']);
            $totalPago    = (int)($pagamentos['totalCount'] ?? 0);

            // Também tenta sem filtro para ver todos os pagamentos
            if ($totalPago === 0) {
                $todosPgtos = $this->chamarApiAsaas('GET', "/subscriptions/{$ass['asaas_id']}/payments", ['limit' => 10]);
                $temPago = false;
                foreach ($todosPgtos['data'] ?? [] as $pgto) {
                    $pgtoStatus = strtoupper($pgto['status'] ?? '');
                    if (in_array($pgtoStatus, ['CONFIRMED', 'RECEIVED'])) {
                        $temPago = true;
                        break;
                    }
                }
            } else {
                $temPago = true;
            }

            // 3. Atualiza assinatura local com status e próxima cobrança
            $this->db->prepare(
                "UPDATE assinaturas SET status = ?, proxima_cobranca = ?, updated_at = NOW() WHERE id = ?"
            )->execute([$status, $apiData['nextDueDate'] ?? null, $assinatura_id]);

            // 4. Ativa usuário APENAS se há pagamento confirmado no Asaas
            if ($temPago) {
                $stP = $this->db->prepare("SELECT slug FROM planos WHERE id = ?");
                $stP->execute([$ass['plano_id']]);
                $plano = $stP->fetch();

                $this->db->prepare(
                    "UPDATE usuarios SET ativo = 1, plano_atual = COALESCE(?, plano_atual), updated_at = NOW() WHERE id = ?"
                )->execute([$plano['slug'] ?? null, $ass['usuario_id']]);

                // Marca assinatura como ativa
                $this->db->prepare(
                    "UPDATE assinaturas SET status = 'ativa', updated_at = NOW() WHERE id = ?"
                )->execute([$assinatura_id]);

                return "✅ Pagamento confirmado no Asaas — usuário ativado com sucesso.";
            }

            // 5. Sem pagamento confirmado — só atualiza status, não ativa
            if (in_array($asaasStatus, ['INACTIVE', 'CANCELLED', 'EXPIRED'])) {
                $this->db->prepare(
                    "UPDATE usuarios SET ativo = 0, updated_at = NOW() WHERE id = ?"
                )->execute([$ass['usuario_id']]);
                return "⚠️ Assinatura {$asaasStatus} e sem pagamentos — usuário desativado.";
            }

            return "⏳ Assinatura {$asaasStatus} mas sem pagamento confirmado ainda. Usuário permanece inativo.";

        } catch (RuntimeException $e) {
            return "❌ Erro ao sincronizar: " . $e->getMessage();
        }
    }

    public function processarWebhook(array $payload): void
    {
        $evento    = $payload['event'] ?? '';
        $paymentId = $payload['payment']['id'] ?? null;
        $subId     = $payload['payment']['subscription'] ?? null;

        $stmt = $this->db->prepare(
            "INSERT INTO asaas_webhooks (evento, asaas_id, payload, processado) VALUES (?, ?, ?, 0)"
        );
        $stmt->execute([$evento, $subId ?? $paymentId, json_encode($payload)]);
        $wid = (int)$this->db->lastInsertId();

        try {
            match ($evento) {
                'PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED'
                    => $this->ativarAssinaturaPorAsaasId($subId, $payload['payment']['value'] ?? 0),
                'PAYMENT_OVERDUE'
                    => $this->marcarVencida($subId),
                'SUBSCRIPTION_CANCELLED'
                    => $this->marcarCancelada($subId),
                default => null,
            };
            $this->db->prepare(
                "UPDATE asaas_webhooks SET processado = 1 WHERE id = ?"
            )->execute([$wid]);
        } catch (Throwable $e) {
            $this->db->prepare(
                "UPDATE asaas_webhooks SET erro = ? WHERE id = ?"
            )->execute([$e->getMessage(), $wid]);
            throw $e;
        }
    }

    // ── Ativações internas ──────────────────────────────────────────────────

    private function ativarAssinaturaPorAsaasId(string $asaasId, float $valor): void
    {
        $stmt = $this->db->prepare(
            "SELECT a.*, p.slug FROM assinaturas a JOIN planos p ON a.plano_id = p.id WHERE a.asaas_id = ?"
        );
        $stmt->execute([$asaasId]);
        $ass = $stmt->fetch();
        if (!$ass) return;

        $proxima = date('Y-m-d', strtotime('+1 month'));
        $this->db->prepare(
            "UPDATE assinaturas
             SET status = 'ativa', total_pago = total_pago + ?,
                 proxima_cobranca = ?, data_vencimento = ?, updated_at = NOW()
             WHERE asaas_id = ?"
        )->execute([$valor, $proxima, $proxima, $asaasId]);

        $this->db->prepare(
            "UPDATE usuarios SET ativo = 1, plano_atual = ?, proxima_cobranca = ? WHERE id = ?"
        )->execute([$ass['slug'], $proxima, $ass['usuario_id']]);
    }

    private function marcarVencida(string $asaasId): void
    {
        $stmt = $this->db->prepare("SELECT usuario_id FROM assinaturas WHERE asaas_id = ?");
        $stmt->execute([$asaasId]);
        $ass = $stmt->fetch();
        $this->db->prepare(
            "UPDATE assinaturas SET status = 'expirada', updated_at = NOW() WHERE asaas_id = ?"
        )->execute([$asaasId]);
        if ($ass) $this->db->prepare("UPDATE usuarios SET ativo = 0 WHERE id = ?")->execute([$ass['usuario_id']]);
    }

    private function marcarCancelada(string $asaasId): void
    {
        $stmt = $this->db->prepare("SELECT usuario_id FROM assinaturas WHERE asaas_id = ?");
        $stmt->execute([$asaasId]);
        $ass = $stmt->fetch();
        $this->db->prepare(
            "UPDATE assinaturas SET status = 'cancelada', updated_at = NOW() WHERE asaas_id = ?"
        )->execute([$asaasId]);
        if ($ass) $this->db->prepare("UPDATE usuarios SET ativo = 0 WHERE id = ?")->execute([$ass['usuario_id']]);
    }

    private function mapearStatus(string $s): string
    {
        return match(strtoupper($s)) {
            'ACTIVE'            => 'ativa',
            'INACTIVE'          => 'expirada',
            'CANCELLED','EXPIRED' => 'cancelada',
            default             => 'pendente',
        };
    }
}
