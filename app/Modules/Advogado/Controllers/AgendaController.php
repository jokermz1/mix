<?php
declare(strict_types=1);

namespace Modules\Advogado\Controllers;

use Core\Controllers\Controller;
use Modules\Advogado\Models\AgendaModel;

/**
 * Controller de Agenda
 * Gerencia a interface e lógica de agenda
 */
class AgendaController extends Controller
{
    private AgendaModel $agendaModel;

    public function __construct()
    {
        parent::__construct();
        $this->agendaModel = new AgendaModel();
    }

    /**
     * Exibe a agenda
     */
    public function index(): void
    {
        $this->requireAuth();
        $this->requireEscritorio();

        $escritorio_id = $this->getEscritorioId();
        $eventos = $this->agendaModel->buscarEventos($escritorio_id);

        $this->view('advogado.agenda.index', [
            'eventos' => $eventos,
            'title' => 'Agenda',
            'total_eventos' => count($eventos)
        ]);
    }

    /**
     * Salva um evento
     */
    public function salvar(): void
    {
        $this->requireAuth();
        $this->requireEscritorio();

        $data = json_decode(file_get_contents('php://input'), true);

        if (!$data) {
            $this->json(['success' => false, 'error' => 'Dados inválidos'], 400);
        }

        $escritorio_id = $this->getEscritorioId();

        try {
            if (!empty($data['id'])) {
                $success = $this->agendaModel->atualizar((int)$data['id'], $escritorio_id, $data);
                $message = 'Evento atualizado com sucesso!';
            } else {
                $success = $this->agendaModel->criar($escritorio_id, $data);
                $message = 'Evento criado com sucesso!';
            }

            if ($success) {
                $this->json(['success' => true, 'message' => $message]);
            } else {
                $this->json(['success' => false, 'error' => 'Erro ao salvar evento'], 500);
            }
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Deleta um evento
     */
    public function deletar(): void
    {
        $this->requireAuth();
        $this->requireEscritorio();

        $id = $_GET['id'] ?? null;

        if (!$id) {
            $this->json(['success' => false, 'error' => 'ID não fornecido'], 400);
        }

        try {
            $success = $this->agendaModel->deletar((int)$id, $this->getEscritorioId());

            if ($success) {
                $this->json(['success' => true, 'message' => 'Evento excluído com sucesso!']);
            } else {
                $this->json(['success' => false, 'error' => 'Erro ao excluir evento'], 500);
            }
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }
}
