<?php
declare(strict_types=1);

namespace Modules\Advogado\Controllers;

use Core\Controllers\Controller;
use Modules\Advogado\Models\ProcessoModel;

/**
 * Controller de Processos
 * Gerencia a interface e lógica de processos
 */
class ProcessoController extends Controller
{
    private ProcessoModel $processoModel;

    public function __construct()
    {
        parent::__construct();
        $this->processoModel = new ProcessoModel();
    }

    /**
     * Lista todos os processos
     */
    public function index(): void
    {
        $this->requireAuth();
        $this->requireEscritorio();

        $escritorio_id = $this->getEscritorioId();
        $fase = $_GET['fase'] ?? '';

        $processos = $this->processoModel->buscarPorEscritorio($escritorio_id, $fase);
        $clientes = $this->processoModel->buscarClientesSelect($escritorio_id);
        $tipos = $this->processoModel->buscarTiposProcesso();

        $this->view('advogado.processos.index', [
            'processos' => $processos,
            'clientes' => $clientes,
            'tipos' => $tipos,
            'fase' => $fase,
            'title' => 'Processos',
            'total_processos' => count($processos)
        ]);
    }

    /**
     * Exibe formulário de criação/edição
     */
    public function form(): void
    {
        $this->requireAuth();
        $this->requireEscritorio();

        $id = $_GET['id'] ?? null;
        $processo = null;

        if ($id) {
            $processo = $this->processoModel->buscarPorId((int)$id);
            // Verificar se o processo pertence ao escritório
            if ($processo && $processo['escritorio_id'] != $this->getEscritorioId()) {
                $this->redirect(base_url('processos.php'));
            }
        }

        $clientes = $this->processoModel->buscarClientesSelect($this->getEscritorioId());
        $tipos = $this->processoModel->buscarTiposProcesso();

        $this->view('advogado.processos.form', [
            'processo' => $processo,
            'clientes' => $clientes,
            'tipos' => $tipos,
            'title' => $id ? 'Editar Processo' : 'Novo Processo',
            'edit_mode' => $id !== null
        ]);
    }

    /**
     * Salva um processo (criação ou edição)
     */
    public function salvar(): void
    {
        $this->requireAuth();
        $this->requireEscritorio();

        $data = json_decode(file_get_contents('php://input'), true);

        if (!$data) {
            $this->json(['success' => false, 'error' => 'Dados inválidos'], 400);
        }

        try {
            if (!empty($data['id'])) {
                // Atualização
                $success = $this->processoModel->atualizar((int)$data['id'], $data);
                $message = 'Processo atualizado com sucesso!';
            } else {
                // Criação
                $success = $this->processoModel->criar($data);
                $message = 'Processo criado com sucesso!';
            }

            if ($success) {
                $this->json(['success' => true, 'message' => $message]);
            } else {
                $this->json(['success' => false, 'error' => 'Erro ao salvar processo'], 500);
            }
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Busca um processo específico (API)
     */
    public function buscar(): void
    {
        $this->requireAuth();
        $this->requireEscritorio();

        $id = $_GET['id'] ?? null;

        if (!$id) {
            $this->json(['error' => 'ID não fornecido'], 400);
        }

        $processo = $this->processoModel->buscarPorId((int)$id);

        if ($processo && $processo['escritorio_id'] == $this->getEscritorioId()) {
            $this->json($processo);
        } else {
            $this->json(['error' => 'Processo não encontrado'], 404);
        }
    }

    /**
     * Deleta um processo
     */
    public function deletar(): void
    {
        $this->requireAuth();
        $this->requireEscritorio();

        $id = $_GET['id'] ?? null;

        if (!$id) {
            $this->json(['success' => false, 'error' => 'ID não fornecido'], 400);
        }

        // Verificar se o processo pertence ao escritório
        $processo = $this->processoModel->buscarPorId((int)$id);
        if (!$processo || $processo['escritorio_id'] != $this->getEscritorioId()) {
            $this->json(['success' => false, 'error' => 'Processo não encontrado'], 404);
        }

        try {
            $success = $this->processoModel->deletar((int)$id);

            if ($success) {
                $this->json(['success' => true, 'message' => 'Processo excluído com sucesso!']);
            } else {
                $this->json(['success' => false, 'error' => 'Erro ao excluir processo'], 500);
            }
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }
}
