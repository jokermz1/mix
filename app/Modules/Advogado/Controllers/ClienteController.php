<?php
declare(strict_types=1);

namespace Modules\Advogado\Controllers;

use Core\Controllers\Controller;
use Modules\Advogado\Models\ClienteModel;

/**
 * Controller de Clientes
 * Gerencia a interface e lógica de clientes
 */
class ClienteController extends Controller
{
    private ClienteModel $clienteModel;

    public function __construct()
    {
        parent::__construct();
        $this->clienteModel = new ClienteModel();
    }

    /**
     * Lista todos os clientes
     */
    public function index(): void
    {
        $this->requireAuth();
        $this->requireEscritorio();

        $escritorio_id = $this->getEscritorioId();
        $search = $_GET['search'] ?? '';

        $clientes = $this->clienteModel->buscarPorEscritorio($escritorio_id, $search);

        $this->view('advogado.clientes.index', [
            'clientes' => $clientes,
            'search' => $search,
            'title' => 'Clientes',
            'total_clientes' => count($clientes)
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
        $cliente = null;

        if ($id) {
            $cliente = $this->clienteModel->buscarPorId((int)$id, $this->getEscritorioId());
        }

        $this->view('advogado.clientes.form', [
            'cliente' => $cliente,
            'title' => $id ? 'Editar Cliente' : 'Novo Cliente',
            'edit_mode' => $id !== null
        ]);
    }

    /**
     * Salva um cliente (criação ou edição)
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
                // Atualização
                $success = $this->clienteModel->atualizar(
                    (int)$data['id'],
                    $escritorio_id,
                    $data
                );
                $message = 'Cliente atualizado com sucesso!';
            } else {
                // Criação
                $success = $this->clienteModel->criar($escritorio_id, $data);
                $message = 'Cliente criado com sucesso!';
            }

            if ($success) {
                $this->json(['success' => true, 'message' => $message]);
            } else {
                $this->json(['success' => false, 'error' => 'Erro ao salvar cliente'], 500);
            }
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Busca um cliente específico (API)
     */
    public function buscar(): void
    {
        $this->requireAuth();
        $this->requireEscritorio();

        $id = $_GET['id'] ?? null;

        if (!$id) {
            $this->json(['error' => 'ID não fornecido'], 400);
        }

        $cliente = $this->clienteModel->buscarPorId((int)$id, $this->getEscritorioId());

        if ($cliente) {
            $this->json($cliente);
        } else {
            $this->json(['error' => 'Cliente não encontrado'], 404);
        }
    }

    /**
     * Deleta um cliente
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
            $success = $this->clienteModel->deletar((int)$id, $this->getEscritorioId());

            if ($success) {
                $this->json(['success' => true, 'message' => 'Cliente excluído com sucesso!']);
            } else {
                $this->json(['success' => false, 'error' => 'Erro ao excluir cliente'], 500);
            }
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }
}
