<?php
declare(strict_types=1);
ini_set('display_errors', '1');
error_reporting(E_ALL);
session_start();

// CORRIGIDO: Caminhos absolutos para incluir os arquivos do sistema
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/auth.php';

// Verificar se usuário está logado
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ' . dirname($_SERVER['PHP_SELF']) . '/../login.php'); 
    exit();
}

// Verificar dependências do gerador
require_once __DIR__ . '/vendor/autoload.php';
use Dompdf\Dompdf;
use PhpOffice\PhpWord\PhpWord;

$usuario_id = (int) $_SESSION['usuario_id'];
$escritorio_id = getEscritorioId();

// CORRIGIDO: Obter conexão com o banco
$db = Database::getConnection();

// Configurações para upload de imagem
$uploadDir = __DIR__ . '/uploads/';
$logoPath = '';

// Criar diretório de uploads se não existir
if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

// Processar upload do logotipo
if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
    $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg'];
    $fileType = $_FILES['logo']['type'];
    
    if (in_array($fileType, $allowedTypes)) {
        $extension = pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION);
        $fileName = 'logo_' . time() . '_' . $usuario_id . '.' . $extension;
        $logoPath = 'uploads/' . $fileName;
        
        if (move_uploaded_file($_FILES['logo']['tmp_name'], __DIR__ . '/' . $logoPath)) {
            // Upload bem-sucedido
        }
    }
}

// Buscar dados do escritório para personalização - CORRIGIDO: usar colunas que existem
$logoEscritorio = null;
try {
    // Primeiro, vamos ver quais colunas existem na tabela escritorios
    $stmt = $db->query("DESCRIBE escritorios");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Verificar se a coluna 'logo' existe
    if (in_array('logo', $columns)) {
        $stmt = $db->prepare("SELECT logo FROM escritorios WHERE id = ?");
        $stmt->execute([$escritorio_id]);
        $escritorio = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!empty($escritorio['logo']) && file_exists(dirname(__DIR__) . '/uploads/escritorios/' . $escritorio['logo'])) {
            $logoEscritorio = dirname(__DIR__) . '/uploads/escritorios/' . $escritorio['logo'];
        }
    }
} catch (PDOException $e) {
    // Ignorar erro se a tabela não tiver a coluna logo
    error_log("Erro ao buscar logo do escritório: " . $e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titulo = $_POST['titulo'] ?? '';
    $contrato = nl2br($_POST['contrato'] ?? '');
    $contratado = $_POST['contratado'] ?? '';
    $contratante = $_POST['contratante'] ?? '';
    $cpf_contratado = $_POST['cpf_contratado'] ?? '';
    $cpf_contratante = $_POST['cpf_contratante'] ?? '';
    $testemunha1 = $_POST['testemunha1'] ?? '';
    $cpf_testemunha1 = $_POST['cpf_testemunha1'] ?? '';
    $testemunha2 = $_POST['testemunha2'] ?? '';
    $cpf_testemunha2 = $_POST['cpf_testemunha2'] ?? '';
    
    $nomeTestemunha1 = !empty($testemunha1) ? $testemunha1 : 'Testemunha 1';
    $nomeTestemunha2 = !empty($testemunha2) ? $testemunha2 : 'Testemunha 2';
    
    $contrato = preg_replace('/\b(CONTRATANTE|CONTRATADA)\b/', '<strong>$1</strong>', $contrato);
    
    $conteudo = "<div style='text-align: center;'>";
    
    // Usar logo do escritório ou o enviado
    $logoUsar = null;
    if (!empty($logoPath) && file_exists(__DIR__ . '/' . $logoPath)) {
        $imageData = base64_encode(file_get_contents(__DIR__ . '/' . $logoPath));
        $logoUsar = 'data:image/' . pathinfo($logoPath, PATHINFO_EXTENSION) . ';base64,' . $imageData;
    } elseif ($logoEscritorio && file_exists($logoEscritorio)) {
        $imageData = base64_encode(file_get_contents($logoEscritorio));
        $ext = pathinfo($logoEscritorio, PATHINFO_EXTENSION);
        $logoUsar = 'data:image/' . $ext . ';base64,' . $imageData;
    }
    
    if ($logoUsar) {
        $conteudo .= "<img src='$logoUsar' style='max-width: 200px; max-height: 100px; margin-bottom: 20px;'><br>";
    }
    
    $conteudo .= "<h3>$titulo</h3>"
              . "</div>"
              . "<p style='text-align: justify;'>$contrato</p>"
              . "<br><h4 style='text-align: center;'>Assinaturas</h4>"
              . "<table width='100%' style='text-align: center; border-collapse: collapse;'>"
              . "<tr>"
              . "<td style='width: 50%;'><strong>CONTRATANTE</strong><br>$contratante<br>CPF/CNPJ: $cpf_contratante</td>"
              . "<td style='width: 50%;'><strong>CONTRATADA</strong><br>$contratado<br>CPF/CNPJ: $cpf_contratado</td>"
              . "</tr>"
              . "</table>"
              . "<br><br><table width='100%' style='text-align: center; border-collapse: collapse;'>"
              . "<tr>"
              . "<td style='width: 50%;'>_________________________<br>$nomeTestemunha1<br>CPF: $cpf_testemunha1</td>"
              . "<td style='width: 50%;'>_________________________<br>$nomeTestemunha2<br>CPF: $cpf_testemunha2</td>"
              . "</tr>"
              . "</table>";
    
    if (isset($_POST['gerar_pdf'])) {
        $dompdf = new Dompdf();
        $dompdf->loadHtml($conteudo);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $dompdf->stream("Contrato_" . date('Ymd_His') . ".pdf");
        exit;
    }
    
    if (isset($_POST['gerar_word'])) {
        $phpWord = new PhpWord();
        $section = $phpWord->addSection();
        
        if ($logoUsar) {
            // Para Word, precisa ser caminho local
            $localLogo = $logoEscritorio ?: (__DIR__ . '/' . $logoPath);
            if (file_exists($localLogo)) {
                $section->addImage($localLogo, [
                    'width' => 100,
                    'height' => 50,
                    'alignment' => 'center'
                ]);
            }
        }
        
        $section->addText($titulo, ['bold' => true, 'size' => 12], ['alignment' => 'center']);
        $section->addText(strip_tags($contrato), [], ['alignment' => 'both']);
        $section->addText("\nAssinaturas:", ['bold' => true], ['alignment' => 'center']);
        
        $table = $section->addTable();
        $table->addRow();
        $table->addCell(5000)->addText("CONTRATANTE\n$contratante\nCPF/CNPJ: $cpf_contratante", ['bold' => true], ['alignment' => 'center']);
        $table->addCell(5000)->addText("CONTRATADA\n$contratado\nCPF/CNPJ: $cpf_contratado", ['bold' => true], ['alignment' => 'center']);
        
        $section->addText("\n");
        $table = $section->addTable();
        $table->addRow();
        $table->addCell(5000)->addText("_________________________\n$nomeTestemunha1\nCPF: $cpf_testemunha1", [], ['alignment' => 'center']);
        $table->addCell(5000)->addText("_________________________\n$nomeTestemunha2\nCPF: $cpf_testemunha2", [], ['alignment' => 'center']);
        
        $objWriter = \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, 'Word2007');
        header("Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document");
        header("Content-Disposition: attachment; filename=Contrato_" . date('Ymd_His') . ".docx");
        $objWriter->save("php://output");
        exit;
    }
}

// Função para escapar HTML
function e($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerador de Contratos - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="../assets/favicon.png">
    <style>
        /* Reset para evitar conflitos com o sidebar */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: #f3f4f6;
        }
        
        .main-content {
            margin-left: 280px;
            padding: 30px;
            min-height: 100vh;
        }
        
        @media (max-width: 1024px) {
            .main-content {
                margin-left: 80px;
            }
        }
        
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 15px;
            }
        }
        
        .gerador-content {
            max-width: 100%;
        }
        
        .card-gerador {
            background: white;
            border-radius: 20px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            overflow: hidden;
            margin-bottom: 30px;
        }
        
        .card-header-gerador {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px 25px;
        }
        
        .card-header-gerador h2 {
            margin: 0;
            font-size: 1.3rem;
            font-weight: 600;
        }
        
        .card-body-gerador {
            padding: 25px;
        }
        
        .form-label {
            font-weight: 600;
            margin-bottom: 8px;
            color: #374151;
            font-size: 0.85rem;
            display: block;
        }
        
        .form-control, 
        input[type="text"], 
        textarea,
        select {
            width: 100%;
            padding: 10px 14px;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            font-size: 0.9rem;
            transition: all 0.2s;
        }
        
        .form-control:focus, 
        input:focus, 
        textarea:focus {
            border-color: #667eea;
            outline: none;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }
        
        .btn-pdf {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.2s;
            cursor: pointer;
        }
        
        .btn-pdf:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(239,68,68,0.4);
            color: white;
        }
        
        .btn-word {
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.2s;
            cursor: pointer;
        }
        
        .btn-word:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(59,130,246,0.4);
            color: white;
        }
        
        .btn-outline-gerador {
            background: transparent;
            border: 2px solid #667eea;
            color: #667eea;
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.2s;
            cursor: pointer;
        }
        
        .btn-outline-gerador:hover {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-color: transparent;
        }
        
        .upload-area {
            border: 2px dashed #e5e7eb;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            background: #f9fafb;
        }
        
        .upload-area:hover {
            border-color: #667eea;
            background: rgba(102,126,234,0.05);
        }
        
        .signature-card {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            border-radius: 15px;
            padding: 20px;
            margin-top: 25px;
        }
        
        .section-title {
            font-size: 0.9rem;
            font-weight: 700;
            color: #667eea;
            margin: 20px 0 15px;
            padding-bottom: 8px;
            border-bottom: 2px solid #e5e7eb;
        }
        
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 15px;
            }
            
            .btn-pdf, .btn-word, .btn-outline-gerador {
                width: 100%;
                margin-bottom: 10px;
            }
        }
        
        .row {
            display: flex;
            flex-wrap: wrap;
            margin: 0 -10px;
        }
        
        .col-12, .col-md-6 {
            padding: 0 10px;
        }
        
        .col-md-6 {
            flex: 0 0 50%;
            max-width: 50%;
        }
        
        .col-12 {
            flex: 0 0 100%;
            max-width: 100%;
        }
        
        @media (max-width: 768px) {
            .col-md-6 {
                flex: 0 0 100%;
                max-width: 100%;
            }
        }
        
        .mb-3 { margin-bottom: 15px; }
        .mb-4 { margin-bottom: 20px; }
        .mt-4 { margin-top: 20px; }
        .gap-3 { gap: 15px; }
        .text-center { text-align: center; }
        .d-flex { display: flex; }
        .flex-wrap { flex-wrap: wrap; }
        .justify-content-center { justify-content: center; }
        .align-items-center { align-items: center; }
        .justify-content-between { justify-content: space-between; }
        .opacity-50 { opacity: 0.5; }
        .fa-2x { font-size: 2rem; }
    </style>
</head>
<body>
    <?php include dirname(__DIR__) . '/sidebar.php'; ?>
    
    <div class="main-content">
        <div class="gerador-content">
            <div class="card-gerador">
                <div class="card-header-gerador">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h2><i class="fas fa-file-signature"></i> Gerador de Contratos</h2>
                            <small style="opacity: 0.9;">Crie documentos profissionais com logotipo e assinaturas</small>
                        </div>
                        <i class="fas fa-file-contract fa-2x opacity-50"></i>
                    </div>
                </div>
                <div class="card-body-gerador">
                    <form method="post" enctype="multipart/form-data" id="contratoForm">
                        <!-- Upload Logotipo -->
                        <div class="mb-4">
                            <label class="form-label">
                                <i class="fas fa-image"></i> Logotipo (JPG ou PNG - Opcional)
                            </label>
                            <div class="upload-area" id="uploadArea">
                                <i class="fas fa-cloud-upload-alt fa-2x"></i>
                                <p class="mt-2 mb-0">Clique para selecionar uma imagem</p>
                                <small class="text-muted">Formatos: JPG, JPEG, PNG</small>
                                <input type="file" class="d-none" name="logo" id="logoInput" accept=".jpg,.jpeg,.png">
                            </div>
                            <div id="logoPreview" class="mt-2 text-center" style="display: none;">
                                <img id="previewImage" src="" style="max-width: 100px; max-height: 50px;">
                            </div>
                        </div>
                        
                        <!-- Título -->
                        <div class="mb-3">
                            <label class="form-label">
                                <i class="fas fa-tag"></i> Título do Contrato *
                            </label>
                            <input type="text" class="form-control" name="titulo" required placeholder="Ex: Contrato de Prestação de Serviços">
                        </div>
                        
                        <!-- Conteúdo -->
                        <div class="mb-3">
                            <label class="form-label">
                                <i class="fas fa-file-alt"></i> Texto do Contrato *
                            </label>
                            <textarea class="form-control" name="contrato" rows="10" required placeholder="Digite o conteúdo do contrato...&#10;Você pode usar CONTRATANTE e CONTRATADA que serão destacados automaticamente"></textarea>
                            <small class="text-muted">As palavras CONTRATANTE e CONTRATADA serão destacadas em negrito</small>
                        </div>
                        
                        <!-- Partes -->
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">
                                    <i class="fas fa-user"></i> Nome do Contratante *
                                </label>
                                <input type="text" class="form-control" name="contratante" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">
                                    <i class="fas fa-id-card"></i> CPF/CNPJ do Contratante *
                                </label>
                                <input type="text" class="form-control" name="cpf_contratante" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">
                                    <i class="fas fa-user-tie"></i> Nome do Contratado *
                                </label>
                                <input type="text" class="form-control" name="contratado" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">
                                    <i class="fas fa-id-card"></i> CPF/CNPJ do Contratado *
                                </label>
                                <input type="text" class="form-control" name="cpf_contratado" required>
                            </div>
                        </div>
                        
                        <!-- Testemunhas -->
                        <div class="section-title">
                            <i class="fas fa-users"></i> Testemunhas
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Nome da Testemunha 1</label>
                                <input type="text" class="form-control" name="testemunha1" placeholder="Opcional">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">CPF da Testemunha 1</label>
                                <input type="text" class="form-control" name="cpf_testemunha1">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Nome da Testemunha 2</label>
                                <input type="text" class="form-control" name="testemunha2" placeholder="Opcional">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">CPF da Testemunha 2</label>
                                <input type="text" class="form-control" name="cpf_testemunha2">
                            </div>
                        </div>
                        
                        <!-- Botões -->
                        <div class="d-flex gap-3 justify-content-center mt-4 flex-wrap">
                            <button type="submit" name="gerar_pdf" class="btn-pdf">
                                <i class="fas fa-file-pdf"></i> Gerar PDF
                            </button>
                            <button type="submit" name="gerar_word" class="btn-word">
                                <i class="fas fa-file-word"></i> Gerar Word
                            </button>
                            <button type="button" class="btn-outline-gerador" onclick="limparFormulario()">
                                <i class="fas fa-eraser"></i> Limpar
                            </button>
                        </div>
                        
                        <!-- Assinatura Digital -->
                        <div class="signature-card">
                            <h5 class="text-center mb-3">
                                <i class="fas fa-pen-fancy"></i> Assine seu documento digitalmente
                            </h5>
                            <div class="d-flex justify-content-center gap-3 flex-wrap">
                                <a href="https://www.docusign.com/pt-br/produtos/assinatura-eletronica/aprender/assinatura-digital-gratuita" 
                                   target="_blank" class="btn btn-outline-primary">
                                    <i class="fas fa-external-link-alt"></i> Assinar com DocuSign
                                </a>
                                <a href="https://www.adobe.com/br/acrobat/online/sign-pdf.html" 
                                   target="_blank" class="btn btn-outline-danger">
                                    <i class="fas fa-external-link-alt"></i> Assinar com Adobe Acrobat
                                </a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        const uploadArea = document.getElementById('uploadArea');
        const logoInput = document.getElementById('logoInput');
        const logoPreview = document.getElementById('logoPreview');
        const previewImage = document.getElementById('previewImage');
        
        if (uploadArea) {
            uploadArea.addEventListener('click', () => logoInput.click());
        }
        
        if (logoInput) {
            logoInput.addEventListener('change', function(e) {
                const file = e.target.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        previewImage.src = e.target.result;
                        logoPreview.style.display = 'block';
                        uploadArea.style.display = 'none';
                    };
                    reader.readAsDataURL(file);
                }
            });
        }
        
        function limparFormulario() {
            if (confirm('Tem certeza que deseja limpar todos os campos?')) {
                document.getElementById('contratoForm').reset();
                if (logoPreview) logoPreview.style.display = 'none';
                if (uploadArea) uploadArea.style.display = 'block';
                alert('Formulário limpo com sucesso!');
            }
        }
        
        document.getElementById('contratoForm').addEventListener('submit', function(e) {
            const titulo = document.querySelector('input[name="titulo"]').value;
            const contrato = document.querySelector('textarea[name="contrato"]').value;
            const contratante = document.querySelector('input[name="contratante"]').value;
            const contratado = document.querySelector('input[name="contratado"]').value;
            
            if (!titulo || !contrato || !contratante || !contratado) {
                e.preventDefault();
                alert('Por favor, preencha todos os campos obrigatórios!');
            }
        });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>