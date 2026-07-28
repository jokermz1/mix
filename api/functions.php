<?php
function formatMoney($value) {
    return 'R$ ' . number_format($value, 2, ',', '.');
}

function formatDate($date) {
    return date('d/m/Y', strtotime($date));
}

function getStatusBadge($status) {
    $badges = [
        'pendente' => '<span class="badge badge-warning">Pendente</span>',
        'pago' => '<span class="badge badge-success">Pago</span>',
        'vencido' => '<span class="badge badge-danger">Vencido</span>',
        'ativo' => '<span class="badge badge-success">Ativo</span>',
        'inativo' => '<span class="badge badge-danger">Inativo</span>'
    ];
    return $badges[$status] ?? '<span class="badge badge-secondary">' . $status . '</span>';
}

function getFaseName($fase) {
    $fases = [
        'tratativa' => '1ª Tratativa',
        'analise' => '2ª Análise',
        'administrativo' => '3ª Administrativo',
        'judicial' => '4ª Judicial',
        'concluido' => '5ª Concluído',
        'desistente' => '6ª Desistente'
    ];
    return $fases[$fase] ?? $fase;
}

function sanitizeInput($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

function generateProtocol() {
    return date('Ymd') . rand(1000, 9999);
}

function logActivity($usuario_id, $acao, $tabela, $registro_id) {
    $db = Database::getConnection();
    $stmt = $db->prepare("INSERT INTO logs (usuario_id, acao, tabela, registro_id, data_hora) 
                          VALUES (?, ?, ?, ?, NOW())");
    $stmt->execute([$usuario_id, $acao, $tabela, $registro_id]);
}

function criarNotificacao($db, $usuario_id, $titulo, $mensagem, $tipo = 'info') {
    try {
        $query = "INSERT INTO notificacoes (usuario_id, titulo, mensagem, tipo, lida, created_at) 
                  VALUES (:usuario_id, :titulo, :mensagem, :tipo, 0, NOW())";
        $stmt = $db->prepare($query);
        $stmt->execute([
            ':usuario_id' => $usuario_id,
            ':titulo' => $titulo,
            ':mensagem' => $mensagem,
            ':tipo' => $tipo
        ]);
        return $db->lastInsertId();
    } catch (PDOException $e) {
        error_log("Erro ao criar notificação: " . $e->getMessage());
        return false;
    }
}

// Função registrarLog (melhorada)
function registrarLog($db, $usuario_id, $acao, $tabela, $registro_id = null) {
    try {
        $query = "INSERT INTO logs (usuario_id, acao, tabela, registro_id, data_hora) 
                  VALUES (:usuario_id, :acao, :tabela, :registro_id, NOW())";
        $stmt = $db->prepare($query);
        $stmt->execute([
            ':usuario_id' => $usuario_id,
            ':acao' => $acao,
            ':tabela' => $tabela,
            ':registro_id' => $registro_id
        ]);
        return true;
    } catch (PDOException $e) {
        error_log("Erro ao registrar log: " . $e->getMessage());
        return false;
    }
}
?>