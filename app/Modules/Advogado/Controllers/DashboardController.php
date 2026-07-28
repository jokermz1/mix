<?php
declare(strict_types=1);

namespace Modules\Advogado\Controllers;

use Core\Controllers\Controller;

/**
 * Controller do Dashboard do Advogado
 * Substitui o dashboard.php tradicional
 */
class DashboardController extends Controller
{
    /**
     * Exibe o dashboard principal
     */
    public function index(): void
    {
        $this->requireAuth();
        $this->requireEscritorio();

        $escritorio_id = $this->getEscritorioId();

        // Estatísticas do dashboard
        $stats = $this->getDashboardStats($escritorio_id);

        // Atividades recentes
        $atividades = $this->getRecentActivities($escritorio_id);

        // Processos pendentes
        $processosPendentes = $this->getPendingProcessos($escritorio_id);

        $this->view('advogado.dashboard.index', [
            'stats' => $stats,
            'atividades' => $atividades,
            'processosPendentes' => $processosPendentes,
            'title' => 'Dashboard'
        ]);
    }

    /**
     * Retorna estatísticas do dashboard
     */
    private function getDashboardStats(int $escritorio_id): array
    {
        $stats = [
            'clientes' => 0,
            'processos' => 0,
            'audiencias' => 0,
            'tarefas' => 0,
        ];

        try {
            // Contar clientes
            $stmt = $this->db->prepare("SELECT COUNT(*) as total FROM clientes WHERE escritorio_id = ?");
            $stmt->execute([$escritorio_id]);
            $stats['clientes'] = (int) $stmt->fetchColumn();

            // Contar processos
            $stmt = $this->db->prepare("SELECT COUNT(*) as total FROM processos WHERE escritorio_id = ?");
            $stmt->execute([$escritorio_id]);
            $stats['processos'] = (int) $stmt->fetchColumn();

            // Contar audiências futuras
            $stmt = $this->db->prepare("SELECT COUNT(*) as total FROM audiencias WHERE escritorio_id = ? AND data >= CURDATE()");
            $stmt->execute([$escritorio_id]);
            $stats['audiencias'] = (int) $stmt->fetchColumn();

            // Contar tarefas pendentes
            $stmt = $this->db->prepare("SELECT COUNT(*) as total FROM agenda WHERE escritorio_id = ? AND status = 'pendente' AND data >= CURDATE()");
            $stmt->execute([$escritorio_id]);
            $stats['tarefas'] = (int) $stmt->fetchColumn();

        } catch (\Exception $e) {
            // Em caso de erro, retorna zeros
        }

        return $stats;
    }

    /**
     * Retorna atividades recentes
     */
    private function getRecentActivities(int $escritorio_id, int $limit = 10): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT * FROM atividades
                WHERE escritorio_id = ?
                ORDER BY created_at DESC
                LIMIT ?
            ");
            $stmt->execute([$escritorio_id, $limit]);
            return $stmt->fetchAll();
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Retorna processos pendentes
     */
    private function getPendingProcessos(int $escritorio_id, int $limit = 5): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT p.*, c.nome as cliente_nome
                FROM processos p
                LEFT JOIN clientes c ON p.cliente_id = c.id
                WHERE p.escritorio_id = ? AND p.status IN ('aberto', 'andamento')
                ORDER BY p.prazo ASC
                LIMIT ?
            ");
            $stmt->execute([$escritorio_id, $limit]);
            return $stmt->fetchAll();
        } catch (\Exception $e) {
            return [];
        }
    }
}
