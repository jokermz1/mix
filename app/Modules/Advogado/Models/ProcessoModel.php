<?php
declare(strict_types=1);

namespace Modules\Advogado\Models;

use Core\Models\Model;

/**
 * Model de Processos
 * Gerencia todas as operações com processos no banco de dados
 */
class ProcessoModel extends Model
{
    protected string $table = 'processos';

    /**
     * Busca processos por escritório com joins
     */
    public function buscarPorEscritorio(int $escritorio_id, string $fase = ''): array
    {
        $sql = "SELECT p.*, c.nome as cliente_nome, tp.nome as tipo_nome 
                FROM {$this->table} p
                JOIN clientes c ON p.cliente_id = c.id
                LEFT JOIN tipos_processo tp ON p.tipo_id = tp.id
                WHERE c.escritorio_id = ?";
        
        $params = [$escritorio_id];

        if (!empty($fase)) {
            $sql .= " AND p.fase = ?";
            $params[] = $fase;
        }

        $sql .= " ORDER BY p.data_distribuicao DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Busca um processo específico por ID
     */
    public function buscarPorId(int $id): ?array
    {
        $sql = "SELECT p.*, c.nome as cliente_nome, c.escritorio_id, tp.nome as tipo_nome 
                FROM {$this->table} p
                JOIN clientes c ON p.cliente_id = c.id
                LEFT JOIN tipos_processo tp ON p.tipo_id = tp.id
                WHERE p.id = ?";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$id]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Cria um novo processo
     */
    public function criar(array $data): bool
    {
        $sql = "INSERT INTO {$this->table} (
            numero, cliente_id, tipo_id, fase, valor_causa, 
            data_distribuicao, vara, comarca, status
        ) VALUES (
            :numero, :cliente_id, :tipo_id, :fase, :valor_causa,
            :data_distribuicao, :vara, :comarca, :status
        )";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':numero' => $data['numero'] ?? null,
            ':cliente_id' => $data['cliente_id'],
            ':tipo_id' => $data['tipo_id'] ?? null,
            ':fase' => $data['fase'] ?? 'inicial',
            ':valor_causa' => $data['valor_causa'] ?? null,
            ':data_distribuicao' => $data['data_distribuicao'] ?? null,
            ':vara' => $data['vara'] ?? null,
            ':comarca' => $data['comarca'] ?? null,
            ':status' => $data['status'] ?? 'aberto'
        ]);
    }

    /**
     * Atualiza um processo existente
     */
    public function atualizar(int $id, array $data): bool
    {
        $sql = "UPDATE {$this->table} SET 
            numero = :numero,
            cliente_id = :cliente_id,
            tipo_id = :tipo_id,
            fase = :fase,
            valor_causa = :valor_causa,
            data_distribuicao = :data_distribuicao,
            vara = :vara,
            comarca = :comarca,
            status = :status
            WHERE id = :id";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':numero' => $data['numero'] ?? null,
            ':cliente_id' => $data['cliente_id'],
            ':tipo_id' => $data['tipo_id'] ?? null,
            ':fase' => $data['fase'] ?? 'inicial',
            ':valor_causa' => $data['valor_causa'] ?? null,
            ':data_distribuicao' => $data['data_distribuicao'] ?? null,
            ':vara' => $data['vara'] ?? null,
            ':comarca' => $data['comarca'] ?? null,
            ':status' => $data['status'] ?? 'aberto',
            ':id' => $id
        ]);
    }

    /**
     * Deleta um processo
     */
    public function deletar(int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM {$this->table} WHERE id = ?");
        return $stmt->execute([$id]);
    }

    /**
     * Conta processos por escritório
     */
    public function contarPorEscritorio(int $escritorio_id): int
    {
        $sql = "SELECT COUNT(*) as total 
                FROM {$this->table} p
                JOIN clientes c ON p.cliente_id = c.id
                WHERE c.escritorio_id = ?";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$escritorio_id]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Busca clientes para select
     */
    public function buscarClientesSelect(int $escritorio_id): array
    {
        $sql = "SELECT id, nome 
                FROM clientes 
                WHERE escritorio_id = ? 
                ORDER BY nome ASC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$escritorio_id]);
        return $stmt->fetchAll();
    }

    /**
     * Busca tipos de processo
     */
    public function buscarTiposProcesso(): array
    {
        $sql = "SELECT id, nome 
                FROM tipos_processo 
                ORDER BY nome ASC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
