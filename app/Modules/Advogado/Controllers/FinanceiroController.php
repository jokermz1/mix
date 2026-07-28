<?php
declare(strict_types=1);

namespace Modules\Advogado\Controllers;

use Core\Controllers\Controller;
use Modules\Advogado\Models\FinanceiroModel;

/**
 * Controller de Financeiro
 * Gerencia a interface e lógica financeira
 */
class FinanceiroController extends Controller
{
    private FinanceiroModel $financeiroModel;

    public function __construct()
    {
        parent::__construct();
        $this->financeiroModel = new FinanceiroModel();
    }

    /**
     * Exibe o painel financeiro
     */
    public function index(): void
    {
        $this->requireAuth();
        $this->requireEscritorio();

        $escritorio_id = $this->getEscritorioId();
        $mes = $_GET['mes'] ?? date('m');
        $ano = $_GET['ano'] ?? date('Y');

        $movimentacoes = $this->financeiroModel->buscarPorEscritorio($escritorio_id);
        $resumo = $this->financeiroModel->buscarResumo($escritorio_id, (int)$mes, (int)$ano);

        $this->view('advogado.financeiro.index', [
            'movimentacoes' => $movimentacoes,
            'resumo' => $resumo,
            'mes' => $mes,
            'ano' => $ano,
            'title' => 'Financeiro'
        ]);
    }

    /**
     * Salva uma movimentação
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
                $success = $this->financeiroModel->atualizar((int)$data['id'], $escritorio_id, $data);
                $message = 'Movimentação atualizada com sucesso!';
            } else {
                $success = $this->financeiroModel->criar($escritorio_id, $data);
                $message = 'Movimentação criada com sucesso!';
            }

            if ($success) {
                $this->json(['success' => true, 'message' => $message]);
            } else {
                $this->json(['success' => false, 'error' => 'Erro ao salvar movimentação'], 500);
            }
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Deleta uma movimentação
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
            $success = $this->financeiroModel->deletar((int)$id, $this->getEscritorioId());

            if ($success) {
                $this->json(['success' => true, 'message' => 'Movimentação excluída com sucesso!']);
            } else {
                $this->json(['success' => false, 'error' => 'Erro ao excluir movimentação'], 500);
            }
        } catch (\Exception $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }
}
