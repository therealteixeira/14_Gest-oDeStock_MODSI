<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pdo = db();
header('Content-Type: text/html; charset=utf-8');

if ((int)$pdo->query('SELECT COUNT(*) FROM utilizadores')->fetchColumn() > 0) {
    exit('<p>Já existem utilizadores. Apaga o ficheiro <code>instalar.php</code>.</p>');
}
$contas = [
    ['Administrador',        'admin@exemplo.pt',   'Admin123!',   'admin'],
    ['Gestor de Stock',      'gestor@exemplo.pt',  'Gestor123!',  'gestor'],
    ['Funcionário Armazém',  'armazem@exemplo.pt', 'Armazem123!', 'armazem'],
];
$st = $pdo->prepare('INSERT INTO utilizadores (nome,email,password_hash,perfil) VALUES (?,?,?,?)');
foreach ($contas as [$n, $e, $p, $perfil]) $st->execute([$n, $e, password_hash($p, PASSWORD_DEFAULT), $perfil]);
echo '<h2>Contas criadas</h2><ul>';
foreach ($contas as [$n, $e, $p]) echo "<li><b>" . htmlspecialchars($e) . "</b> / $p</li>";
echo '</ul><p><a href="login.php">Ir para o login</a>. <b>Agora apaga o ficheiro instalar.php.</b></p>';
