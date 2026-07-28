<?php
http_response_code(503); // Indica manutenção para buscadores
header('Retry-After: 3600'); // Sugere retorno em 1 hora
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema em Manutenção - Fechamento de Prazos</title>

    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            min-height: 100vh;
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 50%, #0f3460 100%);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow-x: hidden;
        }

        /* Elementos decorativos de justiça */
        body::before {
            content: "⚖️";
            position: absolute;
            font-size: 300px;
            opacity: 0.03;
            bottom: -50px;
            left: -80px;
            pointer-events: none;
            transform: rotate(-15deg);
        }

        body::after {
            content: "⚖️";
            position: absolute;
            font-size: 250px;
            opacity: 0.03;
            top: -50px;
            right: -80px;
            pointer-events: none;
            transform: rotate(15deg);
        }

        .container {
            max-width: 650px;
            margin: 20px;
            padding: 50px 40px;
            background: rgba(255, 255, 255, 0.08);
            backdrop-filter: blur(20px);
            border-radius: 28px;
            border: 1px solid rgba(255, 255, 255, 0.15);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            animation: fadeInUp 0.8s ease-out;
            position: relative;
            z-index: 1;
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

        .logo-area {
            margin-bottom: 30px;
        }

        .logo-icon {
            font-size: 64px;
            color: #ffd700;
            filter: drop-shadow(0 0 15px rgba(255, 215, 0, 0.3));
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.05);
            }
        }

        h1 {
            font-size: 36px;
            font-weight: 700;
            margin-bottom: 16px;
            background: linear-gradient(135deg, #fff 0%, #ffd700 100%);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .subtitle {
            font-size: 18px;
            color: rgba(255, 255, 255, 0.9);
            margin-bottom: 25px;
            font-weight: 500;
        }

        .description {
            font-size: 16px;
            line-height: 1.6;
            color: rgba(255, 255, 255, 0.75);
            margin-bottom: 30px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin-bottom: 35px;
        }

        .info-card {
            background: rgba(255, 255, 255, 0.05);
            padding: 18px 12px;
            border-radius: 16px;
            border: 1px solid rgba(255, 255, 255, 0.1);
            transition: all 0.3s ease;
        }

        .info-card:hover {
            background: rgba(255, 255, 255, 0.1);
            transform: translateY(-5px);
            border-color: rgba(255, 215, 0, 0.3);
        }

        .info-card i {
            font-size: 28px;
            color: #ffd700;
            margin-bottom: 12px;
            display: inline-block;
        }

        .info-card h3 {
            font-size: 15px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .info-card p {
            font-size: 13px;
            color: rgba(255, 255, 255, 0.6);
            line-height: 1.4;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 24px;
            background: rgba(255, 152, 0, 0.2);
            border: 1px solid rgba(255, 152, 0, 0.5);
            border-radius: 50px;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 30px;
        }

        .status-badge i {
            font-size: 16px;
            animation: rotate 2s linear infinite;
        }

        @keyframes rotate {
            from {
                transform: rotate(0deg);
            }
            to {
                transform: rotate(360deg);
            }
        }

        .contact-info {
            background: rgba(0, 0, 0, 0.3);
            padding: 20px;
            border-radius: 16px;
            margin-top: 20px;
            text-align: left;
        }

        .contact-info p {
            font-size: 14px;
            margin-bottom: 12px;
            color: rgba(255, 255, 255, 0.7);
        }

        .contact-info p i {
            width: 28px;
            color: #ffd700;
            margin-right: 10px;
        }

        .contact-info a {
            color: #ffd700;
            text-decoration: none;
            transition: color 0.3s;
        }

        .contact-info a:hover {
            color: #fff;
            text-decoration: underline;
        }

        footer {
            margin-top: 35px;
            font-size: 12px;
            color: rgba(255, 255, 255, 0.5);
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            padding-top: 25px;
        }

        .footer-links {
            display: flex;
            justify-content: center;
            gap: 20px;
            margin-bottom: 15px;
        }

        .footer-links a {
            color: rgba(255, 255, 255, 0.6);
            text-decoration: none;
            font-size: 13px;
            transition: color 0.3s;
        }

        .footer-links a:hover {
            color: #ffd700;
        }

        @media (max-width: 600px) {
            .container {
                padding: 35px 25px;
            }
            
            h1 {
                font-size: 28px;
            }
            
            .subtitle {
                font-size: 16px;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            body::before,
            body::after {
                font-size: 150px;
                opacity: 0.05;
            }
        }

        /* Loading dots animation */
        .loading-dots::after {
            content: '...';
            animation: dots 1.5s steps(4, end) infinite;
            display: inline-block;
            width: 24px;
            text-align: left;
        }

        @keyframes dots {
            0%, 20% { content: ''; }
            40% { content: '.'; }
            60% { content: '..'; }
            80%, 100% { content: '...'; }
        }
    </style>
</head>
<body>

    <div class="container">
        <div class="logo-area">
            <i class="fas fa-balance-scale logo-icon"></i>
        </div>
        
        <h1>Atualização do Sistema</h1>
        <div class="subtitle">Fechamento de prazos processuais</div>
        
        <p class="description">
            O sistema jurídico está passando por uma atualização crítica para garantir a segurança 
            e precisão no controle de prazos processuais. Pedimos gentilmente que aguarde.
        </p>

        <div class="status-badge">
            <i class="fas fa-sync-alt"></i>
            <span>Manutenção em andamento</span>
            <span class="loading-dots"></span>
        </div>


        <div class="contact-info">
            <p><i class="fas fa-envelope"></i> <strong>Contato emergencial:</strong> <a href="mailto:suporte@sistemadoadvogado.com.br">suporte@sistemadoadvogado.com.br</a></p>
        </div>

        <footer>
            <div>
                &copy; <?php echo date('Y'); ?> Sistema do Advogado - Todos os direitos reservados
            </div>
        </footer>
    </div>

</body>
</html>