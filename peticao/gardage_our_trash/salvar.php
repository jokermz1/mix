<?php
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);

    if (!$input) {
        echo json_encode(['erro' => 'Dados invÃ¡lidos']);
        exit;
    }

    $titulo = $input['titulo'] ?? '';
    $conteudo = $input['conteudo'] ?? '';

    // Aqui vocÃª pode salvar no banco de dados ou em arquivo
    // Exemplo: salvar em arquivo JSON
    $dados = [
        'titulo' => $titulo,
        'conteudo' => $conteudo,
        'data' => date('c')
    ];

    file_put_contents('documento.json', json_encode($dados, JSON_PRETTY_PRINT));

    echo json_encode(['sucesso' => true]);
} else {
    echo json_encode(['erro' => 'MÃ©todo nÃ£o permitido']);
}
?>



