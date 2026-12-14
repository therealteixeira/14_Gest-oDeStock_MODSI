<?php
require_once __DIR__ . '/includes/bootstrap.php';
if (user()) redirect('index.php');
$pdo = db();
$token = $_GET['token'] ?? $_POST['token'] ?? '';
$hash = hash('sha256', (string)$token);

$st = $pdo->prepare('SELECT id, utilizador_id FROM reset_passwords WHERE token_hash = ? AND usado = 0 AND expira_em > NOW()');
$st->execute([$hash]);
$reset = $st->fetch();
$erro = '';

if ($reset && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $nova = $_POST['nova'] ?? '';
    if (strlen($nova) < 8) $erro = 'A password deve ter pelo menos 8 caracteres.';
    elseif ($nova !== ($_POST['confirmar'] ?? '')) $erro = 'A confirmação não coincide.';
    else {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE utilizadores SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($nova, PASSWORD_DEFAULT), $reset['utilizador_id']]);
        $pdo->prepare('UPDATE reset_passwords SET usado = 1 WHERE utilizador_id = ?')->execute([$reset['utilizador_id']]);
        $pdo->commit();
        $_SESSION['user'] = null; unset($_SESSION['user']);
        auditar('redefinir_password', 'utilizador', (int)$reset['utilizador_id']);
        flash('Password redefinida. Já podes entrar.');
        redirect('login.php');
    }
}
?>
<!DOCTYPE html>
<html lang="pt"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Nova password · <?= e(EMPRESA_NOME) ?></title>
<link rel="icon" href="<?= BASE_URL ?>/assets/img/favicon.png">
<script>try{if(localStorage.getItem('tema')==='escuro')document.documentElement.setAttribute('data-tema','escuro')}catch(e){}</script>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.css') ?>">
<script src="<?= BASE_URL ?>/assets/js/app.js?v=<?= @filemtime(__DIR__ . '/assets/js/app.js') ?>" defer></script>
</head>
<body class="login-body">
<button type="button" class="tema-btn flutuante" data-tema-toggle>🌙 Modo escuro</button>
<div class="login single"><section class="login-form">
  <form method="post">
    <div class="logo-topo"><img src="<?= BASE_URL ?>/assets/img/logo.png" alt="<?= e(EMPRESA_NOME) ?>" width="170" height="59" style="width:170px;max-width:70%;height:auto"></div>
    <h1>Nova password</h1>
    <?php if (!$reset): ?>
      <div class="flash erro">Este link é inválido ou já expirou.</div>
      <p><a href="recuperar.php">Pedir um novo link</a></p>
    <?php else: ?>
      <?php if ($erro): ?><div class="flash erro"><?= e($erro) ?></div><?php endif; ?>
      <?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
      <label>Nova password (mín. 8 caracteres)<input type="password" name="nova" required autofocus autocomplete="new-password"></label>
      <label>Confirmar password<input type="password" name="confirmar" required autocomplete="new-password"></label>
      <button class="btn" type="submit">Guardar password</button>
    <?php endif; ?>
  </form>
</section></div></body></html>
