<?php
/**
 * Funções globais do sistema
 */

/**
 * Registrar log de atividade
 */
function registrarLog($db, $usuario_id, $acao, $tabela, $registro_id, $dados_anteriores = null, $dados_novos = null) {
    try {
        $query = "INSERT INTO logs_atividades (usuario_id, acao, tabela, registro_id, 
                  dados_anteriores, dados_novos, ip, user_agent) 
                  VALUES (:usuario_id, :acao, :tabela, :registro_id, 
                  :dados_anteriores, :dados_novos, :ip, :user_agent)";
        
        $stmt = $db->prepare($query);
        $stmt->execute([
            ':usuario_id' => $usuario_id,
            ':acao' => $acao,
            ':tabela' => $tabela,
            ':registro_id' => $registro_id,
            ':dados_anteriores' => $dados_anteriores ? json_encode($dados_anteriores) : null,
            ':dados_novos' => $dados_novos ? json_encode($dados_novos) : null,
            ':ip' => $_SERVER['REMOTE_ADDR'] ?? null,
            ':user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);
        
        return true;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Criar notificação para usuário
 */
function criarNotificacao($db, $usuario_id, $titulo, $mensagem, $tipo = 'info', $link = null) {
    try {
        $query = "INSERT INTO notificacoes (usuario_id, titulo, mensagem, tipo, link) 
                  VALUES (:usuario_id, :titulo, :mensagem, :tipo, :link)";
        
        $stmt = $db->prepare($query);
        $stmt->execute([
            ':usuario_id' => $usuario_id,
            ':titulo' => $titulo,
            ':mensagem' => $mensagem,
            ':tipo' => $tipo,
            ':link' => $link
        ]);
        
        return true;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Formatar valor monetário
 */
function formatarMoeda($valor) {
    return 'R$ ' . number_format($valor, 2, ',', '.');
}

/**
 * Gerar slug a partir de string
 */
function gerarSlug($string) {
    $string = preg_replace('/[^a-zA-Z0-9]/', '-', $string);
    $string = strtolower($string);
    $string = preg_replace('/-+/', '-', $string);
    return trim($string, '-');
}

/**
 * Verificar permissão do usuário
 */
function verificarPermissao($db, $usuario_id, $permissao) {
    $query = "SELECT nivel_acesso FROM usuarios WHERE id = :id";
    $stmt = $db->prepare($query);
    $stmt->execute([':id' => $usuario_id]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $permissoes = [
        'superadmin' => ['*'],
        'admin' => ['usuarios', 'processos', 'clientes', 'financeiro', 'relatorios'],
        'usuario' => ['processos', 'clientes']
    ];
    
    if ($usuario['nivel_acesso'] == 'superadmin') return true;
    
    return in_array($permissao, $permissoes[$usuario['nivel_acesso']]);
}

/**
 * Upload de arquivo seguro
 */
function uploadArquivo($arquivo, $pasta_destino, $tipos_permitidos = ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx']) {
    if ($arquivo['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'Erro no upload do arquivo'];
    }
    
    $extensao = strtolower(pathinfo($arquivo['name'], PATHINFO_EXTENSION));
    
    if (!in_array($extensao, $tipos_permitidos)) {
        return ['success' => false, 'error' => 'Tipo de arquivo não permitido'];
    }
    
    $max_size = 10 * 1024 * 1024; // 10MB
    if ($arquivo['size'] > $max_size) {
        return ['success' => false, 'error' => 'Arquivo muito grande. Máximo 10MB'];
    }
    
    // Criar pasta se não existir
    if (!file_exists($pasta_destino)) {
        mkdir($pasta_destino, 0777, true);
    }
    
    $nome_arquivo = uniqid() . '_' . date('Ymd_His') . '.' . $extensao;
    $caminho_completo = $pasta_destino . '/' . $nome_arquivo;
    
    if (move_uploaded_file($arquivo['tmp_name'], $caminho_completo)) {
        return [
            'success' => true,
            'nome' => $nome_arquivo,
            'caminho' => $caminho_completo,
            'tamanho' => $arquivo['size']
        ];
    } else {
        return ['success' => false, 'error' => 'Erro ao mover arquivo'];
    }
}

/**
 * Enviar email
 */
function enviarEmail($para, $assunto, $mensagem, $de = null) {
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= "From: " . ($de ?? 'sistema@' . $_SERVER['HTTP_HOST']) . "\r\n";
    
    return mail($para, $assunto, $mensagem, $headers);
}

/**
 * Calcular dias úteis entre duas datas
 */
function diasUteis($data_inicio, $data_fim, $feriados = []) {
    $inicio = new DateTime($data_inicio);
    $fim = new DateTime($data_fim);
    $dias = 0;
    
    while ($inicio <= $fim) {
        $dia_semana = $inicio->format('N');
        if ($dia_semana < 6 && !in_array($inicio->format('Y-m-d'), $feriados)) {
            $dias++;
        }
        $inicio->modify('+1 day');
    }
    
    return $dias;
}

/**
 * Obter notificações não lidas do usuário
 */
function getNotificacoesNaoLidas($db, $usuario_id) {
    $query = "SELECT * FROM notificacoes 
              WHERE usuario_id = :usuario_id AND lida = 0 
              ORDER BY created_at DESC LIMIT 10";
    $stmt = $db->prepare($query);
    $stmt->execute([':usuario_id' => $usuario_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Marcar notificação como lida
 */
function marcarNotificacaoLida($db, $notificacao_id, $usuario_id) {
    $query = "UPDATE notificacoes SET lida = 1, data_leitura = NOW() 
              WHERE id = :id AND usuario_id = :usuario_id";
    $stmt = $db->prepare($query);
    return $stmt->execute([
        ':id' => $notificacao_id,
        ':usuario_id' => $usuario_id
    ]);
}
?>