<?php
session_start();
if (!isset($_SESSION['usuario_id'])) { header('Location: ../login.php'); exit; }
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
if (!isSuperAdmin()) { header('Location: ../dashboard.php'); exit; }

$db  = Database::getConnection();
$msg = $err = '';

// Garante coluna dias_vencimento existe
try {
    $db->exec("ALTER TABLE planos ADD COLUMN IF NOT EXISTS dias_vencimento int(11) NOT NULL DEFAULT 3 COMMENT 'Dias para vencimento da 1ª cobrança'");
} catch (Throwable) {}

$plano = [
    'id' => 0, 'nome' => '', 'slug' => '', 'descricao' => '',
    'valor_mensal' => 0, 'valor_anual' => null,
    'limite_clientes' => 100, 'limite_processos' => 500,
    'recursos' => '[]', 'ativo' => 1, 'destaque' => 0,
    'dias_vencimento' => 3,
];

if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $stmt = $db->prepare("SELECT * FROM planos WHERE id = ?");
    $stmt->execute([$_GET['id']]);
    $row = $stmt->fetch();
    if ($row) $plano = array_merge($plano, $row);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id               = (int)$_POST['id'];
    $nome             = trim($_POST['nome']);
    $slug             = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($_POST['slug'])));
    $descricao        = trim($_POST['descricao']);
    $valor_mensal     = (float)str_replace(',', '.', str_replace('.', '', $_POST['valor_mensal']));
    $valor_anual      = !empty($_POST['valor_anual']) ? (float)str_replace(',', '.', str_replace('.', '', $_POST['valor_anual'])) : null;
    $limite_clientes  = (int)$_POST['limite_clientes'];
    $limite_processos = (int)$_POST['limite_processos'];
    $dias_vencimento  = max(1, (int)($_POST['dias_vencimento'] ?? 3));
    $recursos         = json_encode($_POST['recursos'] ?? []);
    $ativo            = isset($_POST['ativo']) ? 1 : 0;
    $destaque         = isset($_POST['destaque']) ? 1 : 0;

    if (!$nome || $valor_mensal <= 0) {
        $err = 'Nome e valor mensal são obrigatórios.';
    } else {
        try {
            if ($id > 0) {
                $db->prepare("UPDATE planos SET nome=?,slug=?,descricao=?,valor_mensal=?,valor_anual=?,limite_clientes=?,limite_processos=?,dias_vencimento=?,recursos=?,ativo=?,destaque=?,updated_at=NOW() WHERE id=?")
                   ->execute([$nome,$slug,$descricao,$valor_mensal,$valor_anual,$limite_clientes,$limite_processos,$dias_vencimento,$recursos,$ativo,$destaque,$id]);
            } else {
                $db->prepare("INSERT INTO planos (nome,slug,descricao,valor_mensal,valor_anual,limite_clientes,limite_processos,dias_vencimento,recursos,ativo,destaque) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
                   ->execute([$nome,$slug,$descricao,$valor_mensal,$valor_anual,$limite_clientes,$limite_processos,$dias_vencimento,$recursos,$ativo,$destaque]);
            }
            header('Location: plans.php?msg=' . urlencode('✅ Plano salvo com sucesso!'));
            exit;
        } catch (Throwable $e) {
            $err = 'Erro: ' . $e->getMessage();
        }
    }
}

$recursos_array = json_decode($plano['recursos'], true) ?: [];
$allRecursos = [
    'dashboard'     => 'Dashboard',
    'clientes'      => 'Clientes',
    'processos'     => 'Processos',
    'agenda'        => 'Agenda',
    'financeiro'    => 'Financeiro',
    'relatorios'    => 'Relatórios PDF',
    'api'           => 'API',
    'suporte'       => 'Suporte Dedicado',
    'suporte_email' => 'Suporte por E-mail',
];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $plano['id'] ? 'Editar' : 'Novo' ?> Plano — AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="../assets/favicon.png">
    <style>
        *{margin:0;padding:0;box-sizing:border-box}
        body{font-family:'Inter',sans-serif;background:#f5f7fa}
        .main-content{margin-left:280px;padding:24px 30px;min-height:100vh}
        @media(max-width:1024px){.main-content{margin-left:80px}}
        @media(max-width:768px){.main-content{margin-left:0;padding:16px}}
        .top-bar{display:flex;justify-content:space-between;align-items:center;padding:12px 20px;background:#fff;border-radius:12px;margin-bottom:24px;box-shadow:0 1px 3px rgba(0,0,0,.08)}
        .toggle-sidebar{cursor:pointer;font-size:20px;color:#4b5563}
        .user-avatar{width:38px;height:38px;background:linear-gradient(135deg,#667eea,#764ba2);border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff}
        .card{background:#fff;border-radius:16px;padding:28px;max-width:700px;margin:0 auto;box-shadow:0 1px 4px rgba(0,0,0,.08)}
        .card-header{display:flex;align-items:center;gap:12px;margin-bottom:24px;padding-bottom:16px;border-bottom:1px solid #f3f4f6}
        .card-header h2{font-size:1.25rem;font-weight:700;color:#1f2937}
        .section-label{font-size:.75rem;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.05em;margin-bottom:14px;margin-top:20px}
        .form-group{margin-bottom:16px}
        .form-group label{display:block;margin-bottom:6px;font-size:.88rem;font-weight:600;color:#374151}
        .form-group input,.form-group select,.form-group textarea{width:100%;padding:10px 14px;border:2px solid #e5e7eb;border-radius:11px;font-size:.9rem;font-family:inherit;transition:.25s}
        .form-group input:focus,.form-group select:focus,.form-group textarea:focus{outline:none;border-color:#667eea;box-shadow:0 0 0 3px rgba(102,126,234,.1)}
        .form-row{display:grid;grid-template-columns:1fr 1fr;gap:14px}
        .form-row-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px}
        @media(max-width:640px){.form-row,.form-row-3{grid-template-columns:1fr}}
        .checkbox-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px;margin-top:8px}
        .checkbox-item{display:flex;align-items:center;gap:8px;padding:10px 14px;border:2px solid #e5e7eb;border-radius:10px;cursor:pointer;transition:.25s}
        .checkbox-item:hover{border-color:#667eea;background:#f8f9ff}
        .checkbox-item input[type=checkbox]{accent-color:#667eea;width:16px;height:16px}
        .checkbox-item.checked{border-color:#667eea;background:#f0f4ff}
        .toggle-row{display:flex;gap:20px;margin-top:8px}
        .toggle-item{display:flex;align-items:center;gap:8px;cursor:pointer;font-size:.9rem;color:#374151}
        .toggle-item input{accent-color:#667eea;width:16px;height:16px}
        .btn{display:inline-flex;align-items:center;gap:8px;padding:10px 22px;border-radius:11px;border:none;cursor:pointer;font-weight:600;font-size:.9rem;text-decoration:none;transition:.25s}
        .btn-primary{background:linear-gradient(135deg,#667eea,#764ba2);color:#fff}
        .btn-secondary{background:#f3f4f6;color:#374151}
        .btn:hover{opacity:.9;transform:translateY(-1px)}
        .form-actions{display:flex;justify-content:flex-end;gap:12px;margin-top:24px;padding-top:20px;border-top:1px solid #f3f4f6}
        .alert{padding:12px 16px;border-radius:11px;margin-bottom:18px;font-size:.9rem}
        .alert-danger{background:#fee2e2;color:#dc2626}
        .hint{font-size:.78rem;color:#9ca3af;margin-top:4px}
        .price-preview{display:inline-flex;align-items:center;gap:6px;padding:6px 14px;background:#f0f4ff;border-radius:8px;color:#667eea;font-weight:700;font-size:.88rem;margin-top:8px}
    </style>
</head>
<body>
<?php include __DIR__ . '/../sidebar.php'; ?>
<div class="main-content">
    <div class="top-bar">
        <div class="toggle-sidebar" onclick="toggleSidebar()"><i class="fas fa-bars"></i></div>
        <div style="display:flex;align-items:center;gap:12px">
            <span style="font-size:.9rem;color:#374151"><?= htmlspecialchars($_SESSION['usuario_nome']) ?></span>
            <div class="user-avatar"><i class="fas fa-user"></i></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <i class="fas fa-crown" style="color:#667eea;font-size:1.3rem"></i>
            <h2><?= $plano['id'] ? 'Editar Plano' : 'Novo Plano' ?></h2>
        </div>

        <?php if ($err): ?><div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($err) ?></div><?php endif; ?>

        <form method="POST" id="form-plano">
            <input type="hidden" name="id" value="<?= (int)$plano['id'] ?>">

            <p class="section-label"><i class="fas fa-tag"></i> Identificação</p>
            <div class="form-row">
                <div class="form-group">
                    <label>Nome do Plano *</label>
                    <input type="text" name="nome" required value="<?= htmlspecialchars($plano['nome']) ?>" placeholder="Ex: Profissional" oninput="gerarSlug(this.value)">
                </div>
                <div class="form-group">
                    <label>Slug (URL)</label>
                    <input type="text" name="slug" id="slug_input" value="<?= htmlspecialchars($plano['slug']) ?>" placeholder="profissional">
                    <div class="hint">Gerado automaticamente. Letras, números e hífens.</div>
                </div>
            </div>
            <div class="form-group">
                <label>Descrição</label>
                <textarea name="descricao" rows="2" placeholder="Descrição breve do plano"><?= htmlspecialchars($plano['descricao']) ?></textarea>
            </div>

            <p class="section-label"><i class="fas fa-dollar-sign"></i> Valores e Vencimento</p>
            <div class="form-row-3">
                <div class="form-group">
                    <label>Valor Mensal (R$) *</label>
                    <input type="text" name="valor_mensal" required id="val_mensal"
                           value="<?= number_format((float)$plano['valor_mensal'], 2, ',', '.') ?>"
                           placeholder="99,90" oninput="atualizarPreview()">
                </div>
                <div class="form-group">
                    <label>Valor Anual (R$)</label>
                    <input type="text" name="valor_anual"
                           value="<?= $plano['valor_anual'] ? number_format((float)$plano['valor_anual'], 2, ',', '.') : '' ?>"
                           placeholder="999,00 (opcional)">
                    <div class="hint">Deixe em branco para não oferecer anual</div>
                </div>
                <div class="form-group">
                    <label>Dias para 1ª Cobrança</label>
                    <input type="number" name="dias_vencimento" min="1" max="30"
                           value="<?= (int)($plano['dias_vencimento'] ?? 3) ?>"
                           placeholder="3">
                    <div class="hint">Dias após o cadastro para vencer a 1ª cobrança</div>
                </div>
            </div>
            <div id="price-preview" class="price-preview" style="display:none">
                <i class="fas fa-tag"></i> <span id="preview-text"></span>
            </div>

            <p class="section-label"><i class="fas fa-users"></i> Limites</p>
            <div class="form-row">
                <div class="form-group">
                    <label>Limite de Clientes</label>
                    <input type="number" name="limite_clientes" value="<?= (int)$plano['limite_clientes'] ?>" min="1">
                    <div class="hint">Use 99999 para ilimitado</div>
                </div>
                <div class="form-group">
                    <label>Limite de Processos</label>
                    <input type="number" name="limite_processos" value="<?= (int)$plano['limite_processos'] ?>" min="1">
                    <div class="hint">Use 99999 para ilimitado</div>
                </div>
            </div>

            <p class="section-label"><i class="fas fa-list-check"></i> Recursos Incluídos</p>
            <div class="checkbox-grid">
                <?php foreach ($allRecursos as $key => $label): ?>
                <label class="checkbox-item <?= in_array($key, $recursos_array) ? 'checked' : '' ?>">
                    <input type="checkbox" name="recursos[]" value="<?= $key ?>"
                           <?= in_array($key, $recursos_array) ? 'checked' : '' ?>
                           onchange="this.closest('.checkbox-item').classList.toggle('checked', this.checked)">
                    <?= $label ?>
                </label>
                <?php endforeach; ?>
            </div>

            <p class="section-label"><i class="fas fa-cog"></i> Configurações</p>
            <div class="toggle-row">
                <label class="toggle-item">
                    <input type="checkbox" name="ativo" value="1" <?= $plano['ativo'] ? 'checked' : '' ?>>
                    <span>Plano Ativo (visível na landing page)</span>
                </label>
                <label class="toggle-item">
                    <input type="checkbox" name="destaque" value="1" <?= $plano['destaque'] ? 'checked' : '' ?>>
                    <span>Plano em Destaque (tag "Recomendado")</span>
                </label>
            </div>

            <div class="form-actions">
                <a href="plans.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Voltar</a>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Salvar Plano</button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleSidebar(){var s=document.querySelector('.sidebar');if(s){s.classList.toggle('collapsed');localStorage.setItem('sidebarCollapsed',s.classList.contains('collapsed'));}}
document.addEventListener('DOMContentLoaded',function(){var s=document.querySelector('.sidebar');if(s&&localStorage.getItem('sidebarCollapsed')==='true')s.classList.add('collapsed');});

function gerarSlug(v) {
    if (document.getElementById('slug_input').dataset.manual) return;
    var slug = v.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/[^a-z0-9]+/g,'-').replace(/^-+|-+$/g,'');
    document.getElementById('slug_input').value = slug;
}
document.getElementById('slug_input').addEventListener('input', function(){ this.dataset.manual = '1'; });

function atualizarPreview() {
    var v = document.getElementById('val_mensal').value.replace(',','.').replace(/\./g,'');
    // tenta parsear corretamente
    var raw = document.getElementById('val_mensal').value.replace(/\./g,'').replace(',','.');
    var n = parseFloat(raw);
    var preview = document.getElementById('price-preview');
    var txt = document.getElementById('preview-text');
    if (!isNaN(n) && n > 0) {
        txt.textContent = 'R$ ' + n.toFixed(2).replace('.',',') + '/mês';
        preview.style.display = 'inline-flex';
    } else {
        preview.style.display = 'none';
    }
}
atualizarPreview();
</script>
</body>
</html>
