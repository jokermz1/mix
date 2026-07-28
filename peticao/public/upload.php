<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/helpers.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['success' => false, 'erro' => 'Método não permitido']);
  exit;
}

// Aceita "file" (editor SaaS) e "arquivo" (legado petição)
$key = null;
if (isset($_FILES['file'])) $key = 'file';
if (isset($_FILES['arquivo'])) $key = $key ?? 'arquivo';

if ($key === null || !isset($_FILES[$key]) || ($_FILES[$key]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
  http_response_code(400);
  echo json_encode(['success' => false, 'erro' => 'Nenhum arquivo válido enviado', 'expected_field' => 'file']);
  exit;
}

$arquivo = $_FILES[$key];

// Limite extra de segurança (além do php.ini)
$maxBytes = 60 * 1024 * 1024; // 60 MB
if (isset($arquivo['size']) && (int)$arquivo['size'] > $maxBytes) {
  http_response_code(413);
  echo json_encode(['success' => false, 'erro' => 'Arquivo muito grande', 'max_mb' => 60]);
  exit;
}

// Pasta pública do SaaS: /public/uploads
$publicRoot = __DIR__;
$uploadDir  = $publicRoot . '/uploads';

if (!is_dir($uploadDir)) {
  if (!mkdir($uploadDir, 0775, true)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'erro' => 'Não foi possível criar a pasta uploads']);
    exit;
  }
}

// MIME permitido (via finfo)
$tiposPermitidos = [
  'image/jpeg','image/png','image/gif','image/tiff',
  'video/mp4','video/mpeg','video/x-msvideo','video/webm',

  // áudio (mp3, wav, ogg/opus, m4a, aac, flac, webm)
  'audio/mpeg','audio/mp3',
  'audio/wav','audio/x-wav','audio/wave',
  'audio/ogg','application/ogg',
  'audio/webm',
  'audio/mp4','audio/x-m4a',
  'audio/aac','audio/x-aac',
  'audio/flac','audio/x-flac',
  'audio/midi','audio/x-midi','audio/mid',
];

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($arquivo['tmp_name']) ?: ($arquivo['type'] ?? 'application/octet-stream');

if (!in_array($mime, $tiposPermitidos, true)) {
  http_response_code(415);
  echo json_encode(['success' => false, 'erro' => 'Tipo de arquivo não permitido', 'mime' => $mime]);
  exit;
}

// Extensão segura (mapeada por mime)
$extMap = [
  'image/jpeg' => 'jpg',
  'image/png'  => 'png',
  'image/gif'  => 'gif',
  'image/tiff' => 'tiff',
  'video/mp4'  => 'mp4',
  'video/mpeg' => 'mpeg',
  'video/x-msvideo' => 'avi',
  'video/webm' => 'webm',

  'audio/mpeg' => 'mp3',
  'audio/mp3'  => 'mp3',
  'audio/wav'  => 'wav',
  'audio/x-wav'=> 'wav',
  'audio/wave' => 'wav',
  'audio/midi' => 'midi',
  'audio/x-midi' => 'midi',
  'audio/mid'  => 'midi',
  'audio/ogg'  => 'ogg',
  'application/ogg' => 'ogg',
  'audio/webm' => 'webm',
  'audio/mp4'  => 'm4a',
  'audio/x-m4a'=> 'm4a',
  'audio/aac'  => 'aac',
  'audio/x-aac'=> 'aac',
  'audio/flac' => 'flac',
  'audio/x-flac' => 'flac',
];

$ext = $extMap[$mime] ?? strtolower((string)pathinfo($arquivo['name'], PATHINFO_EXTENSION));
$ext = strtolower(preg_replace('/[^a-z0-9]/', '', $ext));
if ($ext === '') $ext = 'bin';

$nomeUnico = uniqid('upload_', true) . '.' . $ext;
$destinoFs = $uploadDir . '/' . $nomeUnico;

if (!move_uploaded_file($arquivo['tmp_name'], $destinoFs)) {
  http_response_code(500);
  echo json_encode(['success' => false, 'erro' => 'Falha ao salvar o arquivo no servidor']);
  exit;
}

// URL pública
$proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host  = $_SERVER['HTTP_HOST'] ?? 'localhost';

// Path/URL com base do app (ex: /peticaosaas/uploads/arquivo.png)
$path = function_exists('app_path') ? app_path('uploads/' . $nomeUnico) : ('/uploads/' . $nomeUnico);
$url  = $proto . '://' . $host . $path;

echo json_encode([
  'success' => true,
  'url'  => $url,
  'path' => $path,
  'mime' => $mime,
]);