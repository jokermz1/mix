<?php
/**
 * API de Clientes - CRUD completo
 * Versão corrigida com escritorio_id e gerenciamento correto de sessão
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Content-Type: application/json');

// Inclui a configuração do banco e funções de autenticação
require_once '../config/database.php';
require_once '../config/auth.php';

// 📌 INICIALIZAÇÃO CORRETA DA SESSÃO USANDO auth.php
// A função 'require_once '../config/auth.php' já chama session_start() se não estiver ativa.
// Portanto, NÃO chamamos session_start() novamente aqui.

// Verificar autenticação (função do auth.php)
if (!isset($_SESSION['usuario_id'])) {
    // Tenta recuperar a sessão pelo ID do cookie, se não funcionar, erro.
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (!isset($_SESSION['usuario_id'])) {
        echo json_encode(['error' => 'Não autorizado - Sessão inválida']);
        exit;
    }
}

$db = Database::getConnection();

// ✅ USAR A FUNÇÃO DO AUTH.PHP PARA PEGAR O ESCRITORIO_ID
$escritorio_id = getEscritorioId();

if (!$escritorio_id) {
    echo json_encode(['error' => 'Escritório não identificado para este usuário']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

try {
    // GET - Buscar clientes
    if ($method === 'GET') {
        if (isset($_GET['id'])) {
            // Buscar um cliente específico
            $stmt = $db->prepare("SELECT * FROM clientes WHERE id = ? AND escritorio_id = ?");
            $stmt->execute([$_GET['id'], $escritorio_id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            echo json_encode($result ?: []);
        } else {
            // Buscar todos ou com search
            $search = isset($_GET['search']) ? trim($_GET['search']) : '';
            
            if (!empty($search)) {
                $stmt = $db->prepare("SELECT * FROM clientes WHERE escritorio_id = ? AND (nome LIKE ? OR cpf_cnpj LIKE ? OR email LIKE ?) ORDER BY nome");
                $stmt->execute([$escritorio_id, "%{$search}%", "%{$search}%", "%{$search}%"]);
            } else {
                $stmt = $db->prepare("SELECT * FROM clientes WHERE escritorio_id = ? ORDER BY nome");
                $stmt->execute([$escritorio_id]);
            }
            
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode($result);
        }
    }
    
    // POST - Salvar cliente
    elseif ($method === 'POST') {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!$data) {
            echo json_encode(['success' => false, 'error' => 'Dados inválidos']);
            exit;
        }
        
        // Verificar se é edição ou criação
        if (!empty($data['id'])) {
            // UPDATE
            $sql = "UPDATE clientes SET 
                nome = :nome,
                telefone = :telefone,
                celular = :celular,
                nascimento = :nascimento,
                tipo_pessoa = :tipo_pessoa,
                cpf_cnpj = :cpf_cnpj,
                rg = :rg,
                nit_pis = :nit_pis,
                senha_gov = :senha_gov,
                foto = :foto,
                email = :email,
                cep = :cep,
                endereco = :endereco,
                numero = :numero,
                complemento = :complemento,
                bairro = :bairro,
                cidade = :cidade,
                estado = :estado,
                profissao = :profissao,
                nacionalidade = :nacionalidade,
                estado_civil = :estado_civil,
                nome_pai = :nome_pai,
                nome_mae = :nome_mae,
                indicador_por = :indicador_por,
                visto_por = :visto_por,
                resumo_fatos = :resumo_fatos,
                observacoes = :observacoes
                WHERE id = :id AND escritorio_id = :escritorio_id";
            
            $stmt = $db->prepare($sql);
            $success = $stmt->execute([
                ':nome' => $data['nome'] ?? '',
                ':telefone' => $data['telefone'] ?? null,
                ':celular' => $data['celular'] ?? null,
                ':nascimento' => $data['nascimento'] ?? null,
                ':tipo_pessoa' => $data['tipo_pessoa'] ?? 'fisica',
                ':cpf_cnpj' => !empty($data['cpf_cnpj']) ? $data['cpf_cnpj'] : null,
                ':rg' => $data['rg'] ?? null,
                ':nit_pis' => $data['nit_pis'] ?? null,
                ':senha_gov' => $data['senha_gov'] ?? null,
                ':foto' => $data['foto'] ?? null,
                ':email' => $data['email'] ?? null,
                ':cep' => $data['cep'] ?? null,
                ':endereco' => $data['endereco'] ?? null,
                ':numero' => $data['numero'] ?? null,
                ':complemento' => $data['complemento'] ?? null,
                ':bairro' => $data['bairro'] ?? null,
                ':cidade' => $data['cidade'] ?? null,
                ':estado' => $data['estado'] ?? null,
                ':profissao' => $data['profissao'] ?? null,
                ':nacionalidade' => $data['nacionalidade'] ?? null,
                ':estado_civil' => $data['estado_civil'] ?? null,
                ':nome_pai' => $data['nome_pai'] ?? null,
                ':nome_mae' => $data['nome_mae'] ?? null,
                ':indicador_por' => $data['indicador_por'] ?? null,
                ':visto_por' => $data['visto_por'] ?? null,
                ':resumo_fatos' => $data['resumo_fatos'] ?? null,
                ':observacoes' => $data['observacoes'] ?? null,
                ':id' => $data['id'],
                ':escritorio_id' => $escritorio_id
            ]);
            
            if ($success) {
                echo json_encode(['success' => true, 'message' => 'Cliente atualizado com sucesso!']);
            } else {
                echo json_encode(['success' => false, 'error' => 'Erro ao atualizar cliente']);
            }
        } else {
            // INSERT
            $sql = "INSERT INTO clientes (
                escritorio_id, nome, telefone, celular, nascimento, tipo_pessoa,
                cpf_cnpj, rg, nit_pis, senha_gov, foto, email,
                cep, endereco, numero, complemento, bairro, cidade,
                estado, profissao, nacionalidade, estado_civil,
                nome_pai, nome_mae, indicador_por, visto_por,
                resumo_fatos, observacoes
            ) VALUES (
                :escritorio_id, :nome, :telefone, :celular, :nascimento, :tipo_pessoa,
                :cpf_cnpj, :rg, :nit_pis, :senha_gov, :foto, :email,
                :cep, :endereco, :numero, :complemento, :bairro, :cidade,
                :estado, :profissao, :nacionalidade, :estado_civil,
                :nome_pai, :nome_mae, :indicador_por, :visto_por,
                :resumo_fatos, :observacoes
            )";
            
            $stmt = $db->prepare($sql);
            $success = $stmt->execute([
                ':escritorio_id' => $escritorio_id,
                ':nome' => $data['nome'] ?? '',
                ':telefone' => $data['telefone'] ?? null,
                ':celular' => $data['celular'] ?? null,
                ':nascimento' => $data['nascimento'] ?? null,
                ':tipo_pessoa' => $data['tipo_pessoa'] ?? 'fisica',
                ':cpf_cnpj' => !empty($data['cpf_cnpj']) ? $data['cpf_cnpj'] : null,
                ':rg' => $data['rg'] ?? null,
                ':nit_pis' => $data['nit_pis'] ?? null,
                ':senha_gov' => $data['senha_gov'] ?? null,
                ':foto' => $data['foto'] ?? null,
                ':email' => $data['email'] ?? null,
                ':cep' => $data['cep'] ?? null,
                ':endereco' => $data['endereco'] ?? null,
                ':numero' => $data['numero'] ?? null,
                ':complemento' => $data['complemento'] ?? null,
                ':bairro' => $data['bairro'] ?? null,
                ':cidade' => $data['cidade'] ?? null,
                ':estado' => $data['estado'] ?? null,
                ':profissao' => $data['profissao'] ?? null,
                ':nacionalidade' => $data['nacionalidade'] ?? null,
                ':estado_civil' => $data['estado_civil'] ?? null,
                ':nome_pai' => $data['nome_pai'] ?? null,
                ':nome_mae' => $data['nome_mae'] ?? null,
                ':indicador_por' => $data['indicador_por'] ?? null,
                ':visto_por' => $data['visto_por'] ?? null,
                ':resumo_fatos' => $data['resumo_fatos'] ?? null,
                ':observacoes' => $data['observacoes'] ?? null
            ]);
            
            if ($success) {
                echo json_encode(['success' => true, 'message' => 'Cliente cadastrado com sucesso!', 'id' => $db->lastInsertId()]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Erro ao cadastrar cliente']);
            }
        }
    }
    
    // DELETE - Remover cliente
    elseif ($method === 'DELETE') {
        $id = isset($_GET['id']) ? $_GET['id'] : 0;
        
        if (!$id) {
            echo json_encode(['success' => false, 'error' => 'ID não informado']);
            exit;
        }
        
        $stmt = $db->prepare("DELETE FROM clientes WHERE id = ? AND escritorio_id = ?");
        $success = $stmt->execute([$id, $escritorio_id]);
        
        if ($success) {
            echo json_encode(['success' => true, 'message' => 'Cliente removido com sucesso!']);
        } else {
            echo json_encode(['success' => false, 'error' => 'Erro ao remover cliente']);
        }
    }
    
    else {
        echo json_encode(['error' => 'Método não suportado']);
    }
    
} catch (PDOException $e) {
    echo json_encode(['error' => 'Erro no banco: ' . $e->getMessage()]);
} catch (Exception $e) {
    echo json_encode(['error' => 'Erro geral: ' . $e->getMessage()]);
}
?>