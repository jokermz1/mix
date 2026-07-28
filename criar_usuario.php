<?php
require_once 'config/database.php';

$db = Database::getConnection();

// Limpar tabelas
$db->exec("SET FOREIGN_KEY_CHECKS = 0");
$db->exec("DELETE FROM usuarios");
$db->exec("DELETE FROM escritorios");
$db->exec("ALTER TABLE usuarios AUTO_INCREMENT = 1");
$db->exec("ALTER TABLE escritorios AUTO_INCREMENT = 1");

// Inserir escritórios
$db->exec("INSERT INTO escritorios (id, nome, cnpj, telefone, email, created_at) VALUES
(1, 'DMacher Tecnologia', '00.000.000/0001-00', '(11) 99999-9999', 'contato@dmacher.com.br', NOW()),
(2, 'Escritório Silva & Advogados', '00.000.000/0001-01', '(11) 88888-8888', 'admin@advsystem.com', NOW()),
(3, 'Escritório Santos Associados', '00.000.000/0001-02', '(11) 77777-7777', 'junior.leanndro@gmail.com', NOW())");

// Gerar hash da senha 'password'
$senha_hash = password_hash('password', PASSWORD_DEFAULT);

// Inserir usuários
$stmt = $db->prepare("INSERT INTO usuarios (id, escritorio_id, nome, cargo, email, senha, nivel_acesso, ativo, created_at) VALUES
(1, 1, 'Super Admin', 'advogado', 'contato@dmacher.com.br', ?, 'superadmin', 1, NOW()),
(2, 2, 'Admin Escritório', 'advogado', 'admin@advsystem.com', ?, 'admin', 1, NOW()),
(3, 3, 'Admin Escritório 2', 'advogado', 'junior.leanndro@gmail.com', ?, 'admin', 1, NOW())");

$stmt->execute([$senha_hash, $senha_hash, $senha_hash]);

$db->exec("SET FOREIGN_KEY_CHECKS = 1");

echo "Usuários criados com sucesso!\n";
echo "Senha: password\n";
echo "Emails:\n";
echo "1. contato@dmacher.com.br\n";
echo "2. admin@advsystem.com\n";
echo "3. junior.leanndro@gmail.com\n";
?>