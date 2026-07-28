<?php
// config/init.php - Incluir em TODAS as páginas
session_start();

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

$db = Database::getConnection();

// FORÇAR que escritorio_id exista na sessão
if (!isset($_SESSION['escritorio_id']) || $_SESSION['escritorio_id'] === null) {
    // Buscar o escritorio_id do usuário no banco
    $stmt = $db->prepare("SELECT escritorio_id FROM usuarios WHERE id = ?");
    $stmt->execute([$_SESSION['usuario_id']]);
    $usuario = $stmt->fetch();
    
    if ($usuario && $usuario['escritorio_id']) {
        $_SESSION['escritorio_id'] = $usuario['escritorio_id'];
    } else {
        // Se ainda não tem, redirecionar para configuração
        header('Location: logout.php?erro=sem_escritorio');
        exit;
    }
}

$escritorio_id = (int) $_SESSION['escritorio_id'];