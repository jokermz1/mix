<?php
declare(strict_types=1);

namespace Core\Controllers;

use Core\Config\Database;

/**
 * Controller Base
 * Todos os controllers devem estender esta classe
 */
abstract class Controller
{
    protected \PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Renderiza uma view
     */
    protected function view(string $view, array $data = []): void
    {
        extract($data);

        $viewPath = ROOT_PATH . '/app/Core/Views/' . str_replace('.', '/', $view) . '.php';

        if (!is_file($viewPath)) {
            throw new \Exception("View não encontrada: {$viewPath}");
        }

        require $viewPath;
    }

    /**
     * Retorna JSON (para APIs)
     */
    protected function json(array $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }

    /**
     * Redireciona para uma URL
     */
    protected function redirect(string $url): void
    {
        header('Location: ' . $url);
        exit;
    }

    /**
     * Verifica se o usuário está autenticado
     */
    protected function requireAuth(): void
    {
        if (!session_has('usuario_id')) {
            $this->redirect(base_url('login.php'));
        }
    }

    /**
     * Verifica se o usuário tem escritório
     */
    protected function requireEscritorio(): void
    {
        if (!session_has('escritorio_id')) {
            // Tentar buscar do banco
            $stmt = $this->db->prepare("SELECT escritorio_id FROM usuarios WHERE id = ?");
            $stmt->execute([session_get('usuario_id')]);
            $usuario = $stmt->fetch();

            if ($usuario && $usuario['escritorio_id']) {
                session_set('escritorio_id', $usuario['escritorio_id']);
            } else {
                $this->redirect(base_url('logout.php?erro=sem_escritorio'));
            }
        }
    }

    /**
     * Retorna o ID do escritório da sessão
     */
    protected function getEscritorioId(): int
    {
        return (int) session_get('escritorio_id', 0);
    }

    /**
     * Retorna o ID do usuário da sessão
     */
    protected function getUserId(): int
    {
        return (int) session_get('usuario_id', 0);
    }
}
