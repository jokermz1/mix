<?php
/**
 * index.php - Ponto de entrada principal do sistema
 */
session_start();

// Se já estiver logado, vai para o dashboard
if (isset($_SESSION['usuario_id'])) {
    header('Location: dashboard.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="refresh" content="2; url=login.php">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema do Advogado - ERP Jurídico</title>
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #0F172A 0%, #1E3A8A 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }

        /* Efeito de bolinhas flutuantes */
        .bubble {
            position: absolute;
            bottom: -100px;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 50%;
            pointer-events: none;
            animation: rise 15s infinite ease-in;
        }

        @keyframes rise {
            0% {
                bottom: -100px;
                transform: translateX(0);
                opacity: 0;
            }
            10% {
                opacity: 0.3;
            }
            90% {
                opacity: 0.3;
            }
            100% {
                bottom: 100%;
                transform: translateX(100px);
                opacity: 0;
            }
        }

        .container {
            text-align: center;
            color: white;
            z-index: 2;
            animation: fadeInUp 0.8s ease;
            padding: 20px;
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .logo {
            font-size: 5rem;
            margin-bottom: 1rem;
            filter: drop-shadow(0 10px 20px rgba(0,0,0,0.2));
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }

        h1 {
            font-size: 2.2rem;
            font-weight: 800;
            margin-bottom: 0.5rem;
            background: linear-gradient(135deg, #fff, #F59E0B);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .subtitle {
            font-size: 1rem;
            opacity: 0.8;
            margin-bottom: 30px;
        }

        /* Loader moderno com 3 bolinhas */
        .spinner {
            display: flex;
            justify-content: center;
            gap: 8px;
            margin: 30px 0;
        }

        .spinner div {
            width: 12px;
            height: 12px;
            background: linear-gradient(135deg, #F59E0B, #FBBF24);
            border-radius: 50%;
            animation: bounce 1.4s ease-in-out infinite;
        }

        .spinner div:nth-child(1) { animation-delay: -0.32s; }
        .spinner div:nth-child(2) { animation-delay: -0.16s; }
        .spinner div:nth-child(3) { animation-delay: 0s; }

        @keyframes bounce {
            0%, 80%, 100% {
                transform: scale(0);
                opacity: 0.5;
            }
            40% {
                transform: scale(1);
                opacity: 1;
            }
        }

        /* Barra de progresso */
        .progress-bar {
            width: 200px;
            height: 3px;
            background: rgba(255,255,255,0.2);
            border-radius: 3px;
            margin: 20px auto 0;
            overflow: hidden;
        }

        .progress {
            width: 0%;
            height: 100%;
            background: linear-gradient(90deg, #F59E0B, #FBBF24);
            border-radius: 3px;
            animation: progress 2s ease forwards;
        }

        @keyframes progress {
            0% { width: 0%; }
            100% { width: 100%; }
        }

        .redirect-text {
            font-size: 0.9rem;
            opacity: 0.7;
            margin-top: 20px;
        }

        .redirect-text a {
            color: #F59E0B;
            text-decoration: none;
            font-weight: 600;
            transition: color 0.3s;
        }

        .redirect-text a:hover {
            color: #FBBF24;
            text-decoration: underline;
        }

        @media (max-width: 768px) {
            .logo { font-size: 3.5rem; }
            h1 { font-size: 1.6rem; }
            .subtitle { font-size: 0.9rem; }
        }
    </style>
</head>
<body>

<?php
// Gera 20 bolinhas flutuantes
for ($i = 1; $i <= 20; $i++) {
    $size = rand(30, 180);
    $left = rand(0, 100);
    $duration = rand(10, 25);
    $delay = rand(0, 20);
    echo "<div class='bubble' style='width: {$size}px; height: {$size}px; left: {$left}%; animation-duration: {$duration}s; animation-delay: -{$delay}s;'></div>";
}
?>

<div class="container">
    <div class="logo">⚖️</div>
    <h1>Sistema do Advogado</h1>
    <p class="subtitle">ERP para Gestão de Processos Jurídicos</p>
    
    <div class="spinner">
        <div></div>
        <div></div>
        <div></div>
    </div>
    
    <div class="progress-bar">
        <div class="progress"></div>
    </div>
    
    <p class="redirect-text">
        <i class="fas fa-arrow-right"></i> Redirecionando para o login...<br>
        <small>Se não for redirecionado, <a href="login.php">clique aqui</a></small>
    </p>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>
<script>
    // Fallback: redireciona após 2 segundos
    setTimeout(function() {
        window.location.href = "login.php";
    }, 2000);
</script>

</body>
</html>
<?php exit(); ?>