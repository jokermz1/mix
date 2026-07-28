<?php
declare(strict_types=1);

/**
 * index_new.php - Novo ponto de entrada usando MVC
 * Este arquivo substituirá gradualmente o index.php atual
 */

// Carregar bootstrap do core
require_once __DIR__ . '/app/Core/bootstrap.php';

// Configurar banco de dados
Core\Config\Database::config([
    'host' => getenv('DB_HOST') ?: 'localhost',
    'name' => getenv('DB_NAME') ?: '',
    'user' => getenv('DB_USER') ?: 'root',
    'pass' => getenv('DB_PASS') ?: '',
]);

// Criar função Database::getConnection compatível com código legado
if (!class_exists('Database')) {
    class Database {
        public static function getConnection(): \PDO
        {
            return Core\Config\Database::getConnection();
        }
    }
}

// Usar Router para rotas MVC
use Core\Router;

// Rotas MVC
Router::get('/', function() {
    if (session_has('usuario_id')) {
        header('Location: index.php/dashboard');
        exit;
    }
    // Se não estiver logado, mostra a página de login
    require ROOT_PATH . '/login.php';
});

// Dashboard
Router::get('/dashboard', 'Modules\Advogado\Controllers\DashboardController@index');

// Clientes
Router::get('/clientes', 'Modules\Advogado\Controllers\ClienteController@index');
Router::get('/clientes/novo', 'Modules\Advogado\Controllers\ClienteController@form');
Router::get('/clientes/editar', 'Modules\Advogado\Controllers\ClienteController@form');
Router::post('/clientes/salvar', 'Modules\Advogado\Controllers\ClienteController@salvar');
Router::get('/clientes/buscar', 'Modules\Advogado\Controllers\ClienteController@buscar');
Router::get('/clientes/deletar', 'Modules\Advogado\Controllers\ClienteController@deletar');

// Processos
Router::get('/processos', 'Modules\Advogado\Controllers\ProcessoController@index');
Router::get('/processos/novo', 'Modules\Advogado\Controllers\ProcessoController@form');
Router::get('/processos/editar', 'Modules\Advogado\Controllers\ProcessoController@form');
Router::post('/processos/salvar', 'Modules\Advogado\Controllers\ProcessoController@salvar');
Router::get('/processos/buscar', 'Modules\Advogado\Controllers\ProcessoController@buscar');
Router::get('/processos/deletar', 'Modules\Advogado\Controllers\ProcessoController@deletar');

// Agenda
Router::get('/agenda', 'Modules\Advogado\Controllers\AgendaController@index');
Router::post('/agenda/salvar', 'Modules\Advogado\Controllers\AgendaController@salvar');
Router::get('/agenda/deletar', 'Modules\Advogado\Controllers\AgendaController@deletar');

// Financeiro
Router::get('/financeiro', 'Modules\Advogado\Controllers\FinanceiroController@index');
Router::post('/financeiro/salvar', 'Modules\Advogado\Controllers\FinanceiroController@salvar');
Router::get('/financeiro/deletar', 'Modules\Advogado\Controllers\FinanceiroController@deletar');

// Dispatch
Router::dispatch();
