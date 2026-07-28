<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
header('Content-Type: application/json');

session_start();

if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['error' => 'Não autorizado']);
    exit();
}

if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
    $uploadDir = '../uploads/clientes/';
    if (!file_exists($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }
    
    $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    
    if (!in_array($ext, $allowed)) {
        echo json_encode(['error' => 'Formato não permitido. Use JPG, PNG ou GIF']);
        exit();
    }
    
    $filename = 'cliente_' . time() . '_' . uniqid() . '.' . $ext;
    $uploadFile = $uploadDir . $filename;
    
    if (move_uploaded_file($_FILES['foto']['tmp_name'], $uploadFile)) {
        echo json_encode(['success' => true, 'filename' => 'uploads/clientes/' . $filename]);
    } else {
        echo json_encode(['error' => 'Erro ao mover o arquivo']);
    }
} else {
    echo json_encode(['error' => 'Nenhum arquivo enviado ou erro no upload']);
}
?>