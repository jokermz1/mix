<?php
header('Content-Type: application/json');

$cep = preg_replace('/[^0-9]/', '', $_GET['cep'] ?? '');

if (strlen($cep) !== 8) {
    echo json_encode(['success' => false, 'error' => 'CEP inválido']);
    exit();
}

$url = "https://viacep.com.br/ws/{$cep}/json/";
$response = @file_get_contents($url);

if ($response === false) {
    echo json_encode(['success' => false, 'error' => 'Erro ao consultar CEP']);
    exit();
}

$data = json_decode($response, true);

if (isset($data['erro'])) {
    echo json_encode(['success' => false, 'error' => 'CEP não encontrado']);
    exit();
}

echo json_encode([
    'success' => true,
    'logradouro' => $data['logradouro'] ?? '',
    'bairro' => $data['bairro'] ?? '',
    'cidade' => $data['localidade'] ?? '',
    'estado' => $data['uf'] ?? ''
]);
?>