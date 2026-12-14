<?php
require_once __DIR__ . '/includes/bootstrap.php';
if (user()) redirect('index.php');
$pdo = db();
$feito = false; $link = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $st = $pdo->prepare('SELECT id, nome FROM utilizadores WHERE email = ? AND ativo = 1');
    $st->execute([$email]);
    if ($u = $st->fetch()) {
        $token = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO reset_passwords (utilizador_id, token_hash, expira_em) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))')
            ->execute([$u['id'], hash('sha256', $token)]);
        $atrasProxy = !empty($_SERVER['HTTP_X_FORWARDED_PROTO']) || !empty($_SERVER['HTTP_CF_CONNECTING_IP']) || !empty($_SERVER['HTTP_X_FORWARDED_FOR']);
        $url = url_app('redefinir.php?token=' . $token);
        $corpoTxt = "Olá {$u['nome']},\n\nRecebemos um pedido para redefinir a password da tua conta " . EMPRESA_NOME . ".\nPara definires uma nova password abre este link (válido durante 1 hora):\n$url\n\nSe não pediste isto, ignora este email: a tua password continua a mesma.\n\n" . EMPRESA_NOME . "\n" . EMPRESA_MORADA . "\nTel. " . EMPRESA_TELEFONE;
        $corpoHtml = email_html('Redefinir a tua password', "Olá {$u['nome']},",
            ['Recebemos um pedido para redefinir a password da tua conta ' . EMPRESA_NOME . '.', 'Carrega no botão abaixo para escolheres uma nova password. Este link é válido durante 1 hora e só pode ser usado uma vez.'],
            'Definir nova password', $url,
            'Não pediste esta alteração? Ignora este email: a tua password continua a mesma e a tua conta está segura.');
        $enviado = enviar_email($email, 'Recuperação de password - ' . EMPRESA_NOME, $corpoTxt, $corpoHtml);
        // Sem email: mostra o link no ecrã SÓ a quem acede diretamente no próprio computador (nunca através do túnel/internet)
        if (!$enviado && MODO_DEV && !$atrasProxy) $link = $url;
        elseif (!$enviado) error_log('Recuperação de password: email não enviado (configura config_email.php)');
        auditar('pedir_recuperacao', 'utilizador', (int)$u['id']);
    }
    $feito = true;   // resposta igual existindo ou não o email
}
?>
<!DOCTYPE html>
<html lang="pt"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Recuperar password · <?= e(EMPRESA_NOME) ?></title>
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
    <h1>Recuperar password</h1>
    <?php if ($feito): ?>
      <div class="flash ok">Se o email existir, enviámos as instruções para redefinir a password.</div>
      <?php if ($link): ?>
        <div class="flash erro"><strong>Modo de desenvolvimento</strong> (sem servidor de email): abre este link para redefinir:<br>
          <a href="<?= e($link) ?>"><?= e($link) ?></a></div>
      <?php endif; ?>
    <?php else: ?>
      <p class="muted">Indica o email da tua conta.</p>
      <?= csrf_field() ?>
      <label>Email<input type="email" name="email" required autofocus></label>
      <button class="btn" type="submit">Enviar instruções</button>
    <?php endif; ?>
    <p style="margin-top:18px"><a href="login.php">← Voltar ao login</a></p>
  </form>
</section></div></body></html>
