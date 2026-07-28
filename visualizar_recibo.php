<?php
// visualizar_recibo.php
session_start();
require_once 'config/database.php';
require_once 'config/auth.php'; // Adicionar para consistência

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

$id = (int) ($_GET['id'] ?? 0);
$usuario_id = (int) $_SESSION['usuario_id'];
$escritorio_id = getEscritorioId(); // Usar função do auth.php

if ($id <= 0) {
    header('Location: recibos.php');
    exit;
}

$db = Database::getConnection();

// ✅ CORRIGIDO: Verificar escritorio_id OU usuario_id
$stmt = $db->prepare("SELECT r.*, c.nome as cliente_nome, c.cpf_cnpj, c.endereco, c.cidade, c.estado
    FROM recibos r 
    LEFT JOIN clientes c ON r.cliente_id = c.id 
    WHERE r.id = ? AND (r.escritorio_id = ? OR r.usuario_id = ?)");
$stmt->execute([$id, $escritorio_id, $usuario_id]);
$recibo = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$recibo) {
    header('Location: recibos.php');
    exit;
}

// Buscar dados do escritório (apenas se existir)
$escritorio = [];
if ($escritorio_id) {
    $stmt = $db->prepare("SELECT nome, cnpj, telefone, email, endereco FROM escritorios WHERE id = ?");
    $stmt->execute([$escritorio_id]);
    $escritorio = $stmt->fetch(PDO::FETCH_ASSOC);
}

function formatarMoeda($valor) {
    return 'R$ ' . number_format($valor, 2, ',', '.');
}

function extenso($valor) {
    $valor = number_format($valor, 2, ',', '.');
    return $valor . " reais";
}

function e($s) {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recibo - <?= e($recibo['numero']) ?></title>
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Times New Roman', Times, serif;
            background: #e5e7eb;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 20px;
        }
        
        .recibo-container {
            max-width: 800px;
            width: 100%;
            margin: 0 auto;
        }
        
        .recibo {
            background: white;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .recibo-header {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 20px;
            text-align: center;
        }
        
        .recibo-header h1 {
            font-size: 28px;
            margin-bottom: 5px;
        }
        
        .recibo-header p {
            font-size: 14px;
            opacity: 0.9;
        }
        
        .recibo-body {
            padding: 30px;
        }
        
        .recibo-title {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .recibo-title h2 {
            font-size: 24px;
            border-bottom: 2px solid #667eea;
            display: inline-block;
            padding-bottom: 5px;
        }
        
        .info-section {
            margin-bottom: 25px;
        }
        
        .info-section h3 {
            font-size: 16px;
            color: #667eea;
            border-bottom: 1px solid #e5e7eb;
            padding-bottom: 5px;
            margin-bottom: 15px;
        }
        
        .info-row {
            display: flex;
            margin-bottom: 8px;
        }
        
        .info-label {
            width: 120px;
            font-weight: bold;
            color: #4b5563;
        }
        
        .info-value {
            flex: 1;
            color: #1f2937;
        }
        
        .valor-destaque {
            font-size: 24px;
            font-weight: bold;
            color: #10b981;
            text-align: center;
            margin: 20px 0;
            padding: 15px;
            background: #f0fdf4;
            border-radius: 8px;
        }
        
        .descricao-box {
            background: #f9fafb;
            padding: 15px;
            border-radius: 8px;
            margin: 20px 0;
            border-left: 4px solid #667eea;
        }
        
        .descricao-box p {
            line-height: 1.6;
            color: #374151;
        }
        
        .assinatura {
            margin-top: 40px;
            text-align: center;
        }
        
        .assinatura-line {
            width: 250px;
            border-top: 1px solid #000;
            margin: 20px auto 10px;
        }
        
        .btn-print {
            display: flex;
            justify-content: center;
            margin-top: 20px;
            gap: 15px;
        }
        
        .btn-print button, .btn-print a {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .btn-print .print {
            background: #667eea;
            color: white;
        }
        
        .btn-print .back {
            background: #e5e7eb;
            color: #374151;
        }
        
        @media print {
            body {
                background: white;
                padding: 0;
            }
            .btn-print {
                display: none;
            }
            .recibo {
                box-shadow: none;
            }
            .recibo-header {
                background: #667eea;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    <div class="recibo-container">
        <div class="recibo">
            <div class="recibo-header">
                <h1><?= e($escritorio['nome'] ?? 'AdvSystem') ?></h1>
                <p><?= e($escritorio['cnpj'] ?? '') ?> | <?= e($escritorio['telefone'] ?? '') ?></p>
                <p><?= e($escritorio['endereco'] ?? '') ?></p>
            </div>
            
            <div class="recibo-body">
                <div class="recibo-title">
                    <h2>RECIBO</h2>
                </div>
                
                <div class="info-section">
                    <h3>Dados do Recibo</h3>
                    <div class="info-row">
                        <div class="info-label">Número:</div>
                        <div class="info-value"><?= e($recibo['numero']) ?></div>
                    </div>
                    <div class="info-row">
                        <div class="info-label">Data Emissão:</div>
                        <div class="info-value"><?= date('d/m/Y', strtotime($recibo['data_emissao'])) ?></div>
                    </div>
                    <div class="info-row">
                        <div class="info-label">Status:</div>
                        <div class="info-value"><?= $recibo['status'] === 'emitido' ? 'Emitido' : 'Cancelado' ?></div>
                    </div>
                </div>
                
                <div class="info-section">
                    <h3>Recebemos de</h3>
                    <div class="info-row">
                        <div class="info-label">Cliente:</div>
                        <div class="info-value"><?= e($recibo['cliente_nome']) ?></div>
                    </div>
                    <?php if ($recibo['cpf_cnpj']): ?>
                    <div class="info-row">
                        <div class="info-label">CPF/CNPJ:</div>
                        <div class="info-value"><?= e($recibo['cpf_cnpj']) ?></div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="valor-destaque">
                    Valor: <?= formatarMoeda($recibo['valor']) ?>
                </div>
                
                <div class="descricao-box">
                    <strong>Referente a:</strong>
                    <p style="margin-top: 8px;"><?= nl2br(e($recibo['descricao'])) ?></p>
                </div>
                
                <div class="assinatura">
                    <p>_____________________________________________</p>
                    <p>Assinatura / Carimbo</p>
                    <p style="margin-top: 10px; font-size: 12px; color: #6b7280;">
                        Documento emitido eletronicamente via AdvSystem
                    </p>
                </div>
            </div>
        </div>
        
        <div class="btn-print">
            <button onclick="window.print()" class="print">
                <i class="fas fa-print"></i> Imprimir / Salvar PDF
            </button>
            <a href="recibos.php" class="back">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>
    </div>
    
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>
</body>
</html>