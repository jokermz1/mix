<?php
declare(strict_types=1);
session_start();
require_once '../config/database.php';
require_once '../config/auth.php';

// 🛡️ Apenas Super Admin
if (!isSuperAdmin()) {
    header('Location: ../dashboard.php');
    exit;
}

$db = Database::getConnection();
$mensagem = '';
$erro = '';

// ============================================================
// 🔍 BUSCAR APENAS ESCRITÓRIOS QUE EXISTEM
// ============================================================
$stmt = $db->query("SELECT id, nome FROM escritorios ORDER BY id");
$escritorios = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ============================================================
// 📋 TABELAS QUE PODEM SER LIMPAS
// ============================================================
$tabelasDisponiveis = [
    'clientes' => ['nome' => 'Clientes', 'icone' => 'fa-users'],
    'profissionais' => ['nome' => 'Profissionais', 'icone' => 'fa-user-tie'],
    'fornecedores' => ['nome' => 'Fornecedores', 'icone' => 'fa-truck'],
    'processos' => ['nome' => 'Processos (Kanban)', 'icone' => 'fa-gavel'],
    'financeiro' => ['nome' => 'Financeiro', 'icone' => 'fa-chart-line'],
    'agenda' => ['nome' => 'Agenda', 'icone' => 'fa-calendar'],
    'caixas' => ['nome' => 'Caixas', 'icone' => 'fa-cash-register'],
    'movimentacoes_caixa' => ['nome' => 'Movimentações', 'icone' => 'fa-exchange-alt'],
    'contratos' => ['nome' => 'Contratos', 'icone' => 'fa-file-signature'],
    'modelos_peticao' => ['nome' => 'Modelos Petição', 'icone' => 'fa-file-alt'],
    'recibos' => ['nome' => 'Recibos', 'icone' => 'fa-receipt'],
    'promissorias' => ['nome' => 'Promissórias', 'icone' => 'fa-file-invoice-dollar']
];

// ============================================================
// 🗑️ PROCESSAR LIMPEZA
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $escritorio_id = (int) ($_POST['escritorio_id'] ?? 0);
    $limparTudo = isset($_POST['limpar_tudo']);
    $tabelasSelecionadas = $_POST['tabelas'] ?? [];

    // Verificar se o escritório existe
    $check = $db->prepare("SELECT id FROM escritorios WHERE id = ?");
    $check->execute([$escritorio_id]);
    if (!$check->fetch()) {
        $erro = '❌ Escritório não encontrado.';
    } elseif (!$escritorio_id) {
        $erro = '❌ Selecione um escritório.';
    } elseif ($limparTudo) {
        try {
            $db->beginTransaction();
            $total = 0;
            foreach (array_keys($tabelasDisponiveis) as $tabela) {
                $check = $db->query("SHOW TABLES LIKE '$tabela'");
                if ($check->rowCount() > 0) {
                    $stmt = $db->prepare("DELETE FROM $tabela WHERE escritorio_id = ?");
                    $stmt->execute([$escritorio_id]);
                    $total += $stmt->rowCount();
                }
            }
            $db->commit();
            
            // Buscar nome do escritório
            $stmt = $db->prepare("SELECT nome FROM escritorios WHERE id = ?");
            $stmt->execute([$escritorio_id]);
            $nome_escritorio = $stmt->fetchColumn();
            
            $mensagem = "✅ Todos os dados do escritório \"$nome_escritorio\" (ID $escritorio_id) foram removidos com sucesso! Total de $total registros excluídos.";
        } catch (Exception $e) {
            $db->rollBack();
            $erro = "❌ Erro ao limpar: " . $e->getMessage();
        }
    } elseif (!empty($tabelasSelecionadas)) {
        try {
            $db->beginTransaction();
            $total = 0;
            foreach ($tabelasSelecionadas as $tabela) {
                if (isset($tabelasDisponiveis[$tabela])) {
                    $check = $db->query("SHOW TABLES LIKE '$tabela'");
                    if ($check->rowCount() > 0) {
                        $stmt = $db->prepare("DELETE FROM $tabela WHERE escritorio_id = ?");
                        $stmt->execute([$escritorio_id]);
                        $total += $stmt->rowCount();
                    }
                }
            }
            $db->commit();
            
            $stmt = $db->prepare("SELECT nome FROM escritorios WHERE id = ?");
            $stmt->execute([$escritorio_id]);
            $nome_escritorio = $stmt->fetchColumn();
            
            $mensagem = "✅ Dados selecionados removidos do escritório \"$nome_escritorio\" (ID $escritorio_id). Total de $total registros excluídos.";
        } catch (Exception $e) {
            $db->rollBack();
            $erro = "❌ Erro ao limpar: " . $e->getMessage();
        }
    } else {
        $erro = "⚠️ Nenhuma tabela selecionada.";
    }
}

function e(?string $s): string {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Limpar Dados por Escritório - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="../assets/favicon.png">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #f3f4f6;
            overflow-x: hidden;
        }

        .admin-wrapper {
            display: flex;
            min-height: 100vh;
        }

        .main-content {
            flex: 1;
            margin-left: 280px;
            min-height: 100vh;
            padding: 30px;
        }

        .container {
            max-width: 900px;
            margin: 0 auto;
        }

        /* Header */
        .page-header {
            margin-bottom: 25px;
        }

        .page-header h1 {
            font-size: 1.8rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
            color: #1f2937;
        }

        .page-header h1 i {
            color: #ef4444;
        }

        .page-header p {
            color: #6b7280;
            margin-top: 8px;
        }

        /* Cards */
        .card {
            background: white;
            border-radius: 20px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }

        .card-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 12px;
            border-bottom: 2px solid #e5e7eb;
        }

        .card-title i {
            color: #667eea;
        }

        /* Alertas */
        .alert {
            padding: 14px 18px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border-left: 4px solid #10b981;
        }
        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border-left: 4px solid #ef4444;
        }
        .alert-warning {
            background: #fef3c7;
            color: #92400e;
            border-left: 4px solid #f59e0b;
        }

        /* Formulário */
        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #374151;
        }

        select, input[type="text"] {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            font-size: 1rem;
            transition: all 0.2s;
            background: white;
        }

        select:focus, input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }

        /* Limpar Tudo - Card Centralizado */
        .clean-all-card {
            background: linear-gradient(135deg, #fff5f5, #ffffff);
            border: 2px solid #fee2e2;
            text-align: center;
            padding: 20px;
            border-radius: 16px;
            margin: 20px 0;
        }

        .clean-all-card label {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            cursor: pointer;
            font-size: 1.1rem;
        }

        .clean-all-card input {
            width: 24px;
            height: 24px;
            cursor: pointer;
            margin: 0;
        }

        .clean-all-card strong {
            color: #dc2626;
        }

        /* Grid de tabelas */
        .tabelas-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
            gap: 12px;
            margin-top: 15px;
        }

        .tabela-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 16px;
            background: #f9fafb;
            border-radius: 12px;
            transition: all 0.2s;
            cursor: pointer;
        }

        .tabela-item:hover {
            background: #f3f4f6;
            transform: translateX(5px);
        }

        .tabela-item input {
            width: 20px;
            height: 20px;
            cursor: pointer;
            margin: 0;
        }

        .tabela-item i {
            width: 24px;
            color: #667eea;
            font-size: 1.1rem;
        }

        .tabela-item span {
            flex: 1;
            font-size: 0.9rem;
            color: #374151;
        }

        /* Botões */
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            font-size: 1rem;
        }

        .btn-danger {
            background: #ef4444;
            color: white;
            width: 100%;
            justify-content: center;
        }

        .btn-danger:hover {
            background: #dc2626;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(239,68,68,0.3);
        }

        .btn-secondary {
            background: #e5e7eb;
            color: #374151;
        }

        .btn-secondary:hover {
            background: #d1d5db;
        }

        hr {
            margin: 20px 0;
            border: none;
            border-top: 1px solid #e5e7eb;
        }

        /* Responsivo */
        @media (max-width: 1024px) {
            .main-content {
                margin-left: 80px;
                padding: 20px;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 15px;
            }
            .tabelas-grid {
                grid-template-columns: 1fr;
            }
            .card {
                padding: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="admin-wrapper">
        <?php include __DIR__ . '/../sidebar.php'; ?>
        
        <main class="main-content">
            <div class="container">
                <!-- Cabeçalho -->
                <div class="page-header">
                    <h1>
                        <i class="fas fa-trash-alt"></i> 
                        Limpar Dados por Escritório
                    </h1>
                    <p><i class="fas fa-exclamation-triangle"></i> Atenção: Esta ação é irreversível. Use com cuidado.</p>
                </div>

                <!-- Mensagens -->
                <?php if ($mensagem): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle fa-lg"></i> 
                        <?= e($mensagem) ?>
                    </div>
                <?php elseif ($erro): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-times-circle fa-lg"></i> 
                        <?= e($erro) ?>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <!-- Card: Selecionar Escritório -->
                    <div class="card">
                        <div class="card-title">
                            <i class="fas fa-building"></i>
                            Selecione o Escritório
                        </div>
                        <div class="form-group">
                            <select name="escritorio_id" required>
                                <option value="">-- Selecione um escritório --</option>
                                <?php foreach ($escritorios as $e): ?>
                                    <option value="<?= $e['id'] ?>">
                                        🏢 <?= e($e['nome']) ?> (ID <?= $e['id'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Card: Limpar Tudo (Centralizado e Destacado) -->
                    <div class="clean-all-card">
                        <label>
                            <input type="checkbox" name="limpar_tudo" value="1" id="limparTudo">
                            <strong>🔥 LIMPAR TODOS OS DADOS DESTE ESCRITÓRIO</strong>
                        </label>
                        <p style="font-size: 0.8rem; color: #dc2626; margin-top: 10px;">
                            <i class="fas fa-skull-crosswalk"></i> Isso removerá TODOS os registros de todas as tabelas abaixo
                        </p>
                    </div>

                    <!-- Card: Ou escolha tabelas específicas -->
                    <div class="card">
                        <div class="card-title">
                            <i class="fas fa-table-list"></i>
                            Ou escolha tabelas específicas para limpar
                        </div>
                        <div class="tabelas-grid">
                            <?php foreach ($tabelasDisponiveis as $key => $tabela): ?>
                                <label class="tabela-item">
                                    <input type="checkbox" name="tabelas[]" value="<?= $key ?>" class="tabela-checkbox">
                                    <i class="fas <?= $tabela['icone'] ?>"></i>
                                    <span><?= $tabela['nome'] ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Botão Executar -->
                    <button type="submit" class="btn btn-danger" onclick="return confirm('⚠️ ATENÇÃO! Isso removerá dados PERMANENTEMENTE. Tem certeza?')">
                        <i class="fas fa-database"></i> Executar Limpeza
                    </button>

                    <!-- Voltar -->
                    <div style="margin-top: 20px; text-align: center;">
                        <a href="users.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> Voltar para Usuários
                        </a>
                    </div>
                </form>
            </div>
        </main>
    </div>

    <script>
        const limparTudo = document.getElementById('limparTudo');
        const tabelasCheckboxes = document.querySelectorAll('.tabela-checkbox');
        
        if (limparTudo) {
            limparTudo.addEventListener('change', function() {
                const disabled = this.checked;
                tabelasCheckboxes.forEach(cb => {
                    cb.disabled = disabled;
                    if (disabled) cb.checked = false;
                });
            });
        }
    </script>
</body>
</html>