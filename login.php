<?php
require_once __DIR__ . '/includes/bootstrap.php';
if (user()) redirect('index.php');

$erro = '';
$aviso = $_SESSION['flash'][0] ?? ''; unset($_SESSION['flash']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';
    $st = db()->prepare('SELECT * FROM utilizadores WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();
    if ($u && $u['ativo'] && password_verify($pass, $u['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => (int)$u['id'], 'nome' => $u['nome'], 'perfil' => $u['perfil']];
        auditar('login', 'sessao', (int)$u['id']);
        redirect('index.php');
    }
    auditar('login_falhado', 'sessao', null, $email);
    $erro = ($u && !$u['ativo']) ? 'Conta desativada. Contacta o administrador.' : 'Email ou password incorretos.';
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Entrar · <?= e(EMPRESA_NOME) ?></title>
<link rel="icon" href="<?= BASE_URL ?>/assets/img/favicon.png">
<script>try{if(localStorage.getItem('tema')==='escuro')document.documentElement.setAttribute('data-tema','escuro')}catch(e){}</script>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.css') ?>">
<script src="<?= BASE_URL ?>/assets/js/app.js?v=<?= @filemtime(__DIR__ . '/assets/js/app.js') ?>" defer></script>
</head>
<body class="login-body">
<button type="button" class="tema-btn flutuante" data-tema-toggle>🌙 Modo escuro</button>
<div class="login">
  <section class="login-brand">
    <div class="logo-card"><img src="<?= BASE_URL ?>/assets/img/logo.png" alt="<?= e(EMPRESA_NOME) ?>" width="240" height="83" style="width:240px;max-width:100%;height:auto"></div>
    <p>Gestão de stocks de material elétrico, simples e sempre atualizada.</p>
    <address><?= e(EMPRESA_MORADA) ?><br>Tel. <?= e(EMPRESA_TELEFONE) ?></address>
  </section>
  <section class="login-form">
    <form method="post" autocomplete="on">
      <h1>Bem-vindo</h1>
      <p class="muted">Entra com a tua conta para continuar.</p>
      <?php if ($aviso): ?><div class="flash ok"><?= e($aviso) ?></div><?php endif; ?>
      <?php if ($erro): ?><div class="flash erro"><?= e($erro) ?></div><?php endif; ?>
      <?= csrf_field() ?>
      <label>Email
        <input type="email" name="email" required autofocus value="<?= e($_POST['email'] ?? '') ?>">
      </label>
      <label>Password
        <div class="pass">
          <input type="password" name="password" id="password" required>
          <button type="button" class="link" data-toggle-pass="password">Mostrar</button>
        </div>
      </label>
      <button class="btn" type="submit">Entrar</button>
      <p style="margin-top:14px;text-align:center"><a href="recuperar.php">Esqueci-me da password</a></p>
    </form>
  </section>
</div>
</body>
</html>
