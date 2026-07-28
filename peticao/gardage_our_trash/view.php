<?php
require_once 'config/database.php';

if (!isset($_GET['id'])) {
    die('Documento nÃ£o encontrado!');
}

$public_id = $_GET['id'];
$database = new Database();
$db = $database->getConnection();

if ($db) {
    // Atualizar contador de visualizaÃ§Ãµes
    $updateQuery = "UPDATE documentos SET visualizacoes = visualizacoes + 1 WHERE public_id = :public_id";
    $updateStmt = $db->prepare($updateQuery);
    $updateStmt->bindParam(':public_id', $public_id);
    $updateStmt->execute();
    
    // Buscar documento
    $query = "SELECT titulo, conteudo, configs FROM documentos WHERE public_id = :public_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':public_id', $public_id);
    $stmt->execute();
    
    if ($stmt->rowCount() > 0) {
        $documento = $stmt->fetch(PDO::FETCH_ASSOC);
        $configs = json_decode($documento['configs'], true);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($documento['titulo']); ?></title>
    <style>
        /* SEU CSS COMPLETO AQUI - mas em modo view */
        :root {
          --cor-primaria: #6366f1;
          --cor-secundaria: #8b5cf6;
          --cor-fundo: #f8fafc;
          --cor-texto: #1e293b;
          --sombra: 0 4px 12px rgba(0,0,0,0.08);
          --borda-raio: 16px;
        }

        * {
          box-sizing: border-box;
          margin: 0;
          padding: 0;
        }

        body {
          font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
          background: var(--cor-fundo);
          color: var(--cor-texto);
          padding: 20px;
          min-height: 100vh;
        }

        .documento-header {
          text-align: center;
          margin-bottom: 30px;
          padding: 20px;
          background: white;
          border-radius: var(--borda-raio);
          box-shadow: var(--sombra);
          max-width: 800px;
          margin: 20px auto;
        }

        .documento-titulo {
          font-size: <?php echo $configs['tamanhoTitulo'] ?? '36'; ?>px;
          color: <?php echo $configs['corTitulo'] ?? '#6366f1'; ?>;
          padding: 12px;
          margin-bottom: 16px;
        }

        .conteudo-view {
          display: flex;
          flex-direction: column;
          gap: 24px;
          padding-bottom: 40px;
        }

        .item {
          background: white;
          padding: 20px;
          border-radius: var(--borda-raio);
          box-shadow: var(--sombra);
          max-width: 800px;
          margin: 0 auto;
        }

        .item img, .item video, .item audio {
          max-width: 100%;
          display: block;
          margin: 0 auto 16px;
          border-radius: 12px;
        }

        .item-texto {
          width: 100%;
          min-height: auto;
          padding: 14px;
          font-size: 16px;
          font-family: inherit;
          color: var(--cor-texto);
          background: transparent;
          border: none;
        }

        .item-divisor {
          height: 3px;
          background: linear-gradient(to right, transparent, var(--cor-primaria), transparent);
          border: none;
          margin: 20px 0;
        }

        /* Esconder controles de ediÃ§Ã£o */
        .item-actions, .size-controls, .barra-insercao, .editor-header, .barra-ferramentas {
          display: none !important;
        }

        @media (max-width: 600px) {
          body {
            padding: 10px;
          }
        }
    </style>
</head>
<body>
    <div class="documento-header">
        <h1 class="documento-titulo"><?php echo htmlspecialchars($documento['titulo']); ?></h1>
    </div>

    <div class="conteudo-view">
        <?php echo $documento['conteudo']; ?>
    </div>

    <script>
        // Remover atributos de ediÃ§Ã£o
        document.querySelectorAll('[contenteditable="true"]').forEach(el => {
            el.removeAttribute('contenteditable');
        });

        // Remover qualquer elemento de aÃ§Ã£o que possa ter sobrado
        document.querySelectorAll('.item-actions, .size-controls').forEach(el => {
            el.remove();
        });
    </script>
</body>
</html>
<?php
    } else {
        die('Documento nÃ£o encontrado!');
    }
} else {
    die('Erro de conexÃ£o com o banco de dados!');
}
?>



