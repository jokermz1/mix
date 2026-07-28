<?php
declare(strict_types=1);

namespace Modules\Advogado\Models;

use Core\Models\Model;

/**
 * Model de Agenda
 * Gerencia todas as operações com agenda no banco de dados
 */
class AgendaModel extends Model
{
    protected string $table = 'agenda';

    /**
     * Busca eventos por escritório
     */
    public function buscarEventos(int $escritorio_id): array
    {
        $sql = "SELECT a.*, 
                c.nome as cliente_nome, 
                p.titulo as processo_titulo,
                p.numero as processo_numero
                FROM {$this->table} a 
                LEFT JOIN clientes c ON a.cliente_id = c.id 
                LEFT JOIN processos p ON a.processo_id = p.id 
                WHERE a.escritorio_id = ?
                AND (a.status != 'cancelado' OR a.status IS NULL)
                ORDER BY a.data_inicio";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$escritorio_id]);
        return $stmt->fetchAll();
    }

    /**
     * Busca um evento específico
     */
    public function buscarPorId(int $id, int $escritorio_id): ?array
    {
        $sql = "SELECT a.*, 
                c.nome as cliente_nome, 
                p.titulo as processo_titulo
                FROM {$this->table} a 
                LEFT JOIN clientes c ON a.cliente_id = c.id 
                LEFT JOIN processos p ON a.processo_id = p.id 
                WHERE a.id = ? AND a.escritorio_id = ?";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$id, $escritorio_id]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Cria um novo evento
     */
    public function criar(int $escritorio_id, array $data): bool
    {
        $sql = "INSERT INTO {$this->table} (
            escritorio_id, titulo, descricao, data_inicio, data_fim,
            cliente_id, processo_id, tipo, status, local
        ) VALUES (
            :escritorio_id, :titulo, :descricao, :data_inicio, :data_fim,
            :cliente_id, :processo_id, :tipo, :status, :local
        )";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':escritorio_id' => $escritorio_id,
            ':titulo' => $data['titulo'] ?? '',
            ':descricao' => $data['descricao'] ?? null,
            ':data_inicio' => $data['data_inicio'] ?? null,
            ':data_fim' => $data['data_fim'] ?? null,
            ':cliente_id' => $data['cliente_id'] ?? null,
            ':processo_id' => $data['processo_id'] ?? null,
            ':tipo' => $data['tipo'] ?? 'compromisso',
            ':status' => $data['status'] ?? 'pendente',
            ':local' => $data['local'] ?? null
        ]);
    }

    /**
     * Atualiza um evento
     */
    public function atualizar(int $id, int $escritorio_id, array $data): bool
    {
        $sql = "UPDATE {$this->table} SET 
            titulo = :titulo,
            descricao = :descricao,
            data_inicio = :data_inicio,
            data_fim = :data_fim,
            cliente_id = :cliente_id,
            processo_id = :processo_id,
            tipo = :tipo,
            status = :status,
            local = :local
            WHERE id = :id AND escritorio_id = :escritorio_id";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':titulo' => $data['titulo'] ?? '',
            ':descricao' => $data['descricao'] ?? null,
            ':data_inicio' => $data['data_inicio'] ?? null,
            ':data_fim' => $data['data_fim'] ?? null,
            ':cliente_id' => $data['cliente_id'] ?? null,
            ':processo_id' => $data['processo_id'] ?? null,
            ':tipo' => $data['tipo'] ?? 'compromisso',
            ':status' => $data['status'] ?? 'pendente',
            ':local' => $data['local'] ?? null,
            ':id' => $id,
            ':escritorio_id' => $escritorio_id
        ]);
    }

    /**
     * Deleta um evento
     */
    public function deletar(int $id, int $escritorio_id): bool
    {
        $stmt = $this->db->prepare("
            DELETE FROM {$this->table} 
            WHERE id = ? AND escritorio_id = ?
        ");
        return $stmt->execute([$id, $escritorio_id]);
    }

    /**
     * Conta eventos pendentes
     */
    public function contarPendentes(int $escritorio_id): int
    {
        $sql = "SELECT COUNT(*) as total 
                FROM {$this->table} 
                WHERE escritorio_id = ? 
                AND status = 'pendente' 
                AND data_inicio >= CURDATE()";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$escritorio_id]);
        return (int) $stmt->fetchColumn();
    }
}
