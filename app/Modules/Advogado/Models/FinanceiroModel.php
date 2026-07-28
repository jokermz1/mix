<?php
declare(strict_types=1);

namespace Modules\Advogado\Models;

use Core\Models\Model;

/**
 * Model de Financeiro
 * Gerencia todas as operações financeiras no banco de dados
 */
class FinanceiroModel extends Model
{
    protected string $table = 'financeiro';

    /**
     * Busca movimentações por escritório
     */
    public function buscarPorEscritorio(int $escritorio_id, string $tipo = '', string $status = ''): array
    {
        $sql = "SELECT f.*, c.nome as cliente_nome 
                FROM {$this->table} f
                LEFT JOIN clientes c ON f.cliente_id = c.id
                WHERE f.escritorio_id = ?";
        
        $params = [$escritorio_id];

        if (!empty($tipo)) {
            $sql .= " AND f.tipo = ?";
            $params[] = $tipo;
        }

        if (!empty($status)) {
            $sql .= " AND f.status = ?";
            $params[] = $status;
        }

        $sql .= " ORDER BY f.data_vencimento DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Busca resumo financeiro por período
     */
    public function buscarResumo(int $escritorio_id, int $mes, int $ano): array
    {
        // Receitas do mês
        $sql = "SELECT SUM(valor) as total FROM {$this->table} 
                WHERE tipo = 'receber' 
                AND MONTH(data_vencimento) = ? 
                AND YEAR(data_vencimento) = ?
                AND status != 'cancelado'
                AND escritorio_id = ?";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$mes, $ano, $escritorio_id]);
        $receitas = (float)($stmt->fetchColumn() ?? 0);

        // Despesas do mês
        $sql = "SELECT SUM(valor) as total FROM {$this->table} 
                WHERE tipo = 'pagar' 
                AND MONTH(data_vencimento) = ? 
                AND YEAR(data_vencimento) = ?
                AND status != 'cancelado'
                AND escritorio_id = ?";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$mes, $ano, $escritorio_id]);
        $despesas = (float)($stmt->fetchColumn() ?? 0);

        // Recebidas
        $sql = "SELECT SUM(valor) as total FROM {$this->table} 
                WHERE tipo = 'receber' 
                AND MONTH(data_pagamento) = ? 
                AND YEAR(data_pagamento) = ?
                AND status = 'pago'
                AND escritorio_id = ?";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$mes, $ano, $escritorio_id]);
        $recebidas = (float)($stmt->fetchColumn() ?? 0);

        // Pagas
        $sql = "SELECT SUM(valor) as total FROM {$this->table} 
                WHERE tipo = 'pagar' 
                AND MONTH(data_pagamento) = ? 
                AND YEAR(data_pagamento) = ?
                AND status = 'pago'
                AND escritorio_id = ?";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$mes, $ano, $escritorio_id]);
        $pagas = (float)($stmt->fetchColumn() ?? 0);

        return [
            'receitas' => $receitas,
            'despesas' => $despesas,
            'recebidas' => $recebidas,
            'pagas' => $pagas,
            'saldo' => $recebidas - $pagas
        ];
    }

    /**
     * Cria uma movimentação financeira
     */
    public function criar(int $escritorio_id, array $data): bool
    {
        $sql = "INSERT INTO {$this->table} (
            escritorio_id, cliente_id, tipo, descricao, valor,
            data_vencimento, data_pagamento, status, categoria
        ) VALUES (
            :escritorio_id, :cliente_id, :tipo, :descricao, :valor,
            :data_vencimento, :data_pagamento, :status, :categoria
        )";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':escritorio_id' => $escritorio_id,
            ':cliente_id' => $data['cliente_id'] ?? null,
            ':tipo' => $data['tipo'] ?? 'receber',
            ':descricao' => $data['descricao'] ?? '',
            ':valor' => $data['valor'] ?? 0,
            ':data_vencimento' => $data['data_vencimento'] ?? null,
            ':data_pagamento' => $data['data_pagamento'] ?? null,
            ':status' => $data['status'] ?? 'pendente',
            ':categoria' => $data['categoria'] ?? null
        ]);
    }

    /**
     * Atualiza uma movimentação
     */
    public function atualizar(int $id, int $escritorio_id, array $data): bool
    {
        $sql = "UPDATE {$this->table} SET 
            cliente_id = :cliente_id,
            tipo = :tipo,
            descricao = :descricao,
            valor = :valor,
            data_vencimento = :data_vencimento,
            data_pagamento = :data_pagamento,
            status = :status,
            categoria = :categoria
            WHERE id = :id AND escritorio_id = :escritorio_id";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':cliente_id' => $data['cliente_id'] ?? null,
            ':tipo' => $data['tipo'] ?? 'receber',
            ':descricao' => $data['descricao'] ?? '',
            ':valor' => $data['valor'] ?? 0,
            ':data_vencimento' => $data['data_vencimento'] ?? null,
            ':data_pagamento' => $data['data_pagamento'] ?? null,
            ':status' => $data['status'] ?? 'pendente',
            ':categoria' => $data['categoria'] ?? null,
            ':id' => $id,
            ':escritorio_id' => $escritorio_id
        ]);
    }

    /**
     * Deleta uma movimentação
     */
    public function deletar(int $id, int $escritorio_id): bool
    {
        $stmt = $this->db->prepare("
            DELETE FROM {$this->table} 
            WHERE id = ? AND escritorio_id = ?
        ");
        return $stmt->execute([$id, $escritorio_id]);
    }
}
