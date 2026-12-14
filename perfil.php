<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
$pdo = db();
$erro = '';

$temTel = (bool)$pdo->query("SHOW COLUMNS FROM utilizadores LIKE 'telefone'")->fetch();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'telefone' && $temTel) {
    csrf_check();
    $tel = trim($_POST['telefone'] ?? '');
    if ($tel !== '' && !preg_match('/^[+()\d\s\-]{6,30}$/', $tel)) { flash('Número de telefone inválido.', 'erro'); }
    else {
        $pdo->prepare('UPDATE utilizadores SET telefone = ? WHERE id = ?')->execute([$tel ?: null, user()['id']]);
        auditar('editar', 'utilizador', (int)user()['id'], 'telefone');
        flash('Telefone guardado.');
    }
    redirect('perfil.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $atual = $_POST['atual'] ?? '';
    $nova = $_POST['nova'] ?? '';
    $conf = $_POST['confirmar'] ?? '';
    $st = $pdo->prepare('SELECT password_hash FROM utilizadores WHERE id = ?');
    $st->execute([user()['id']]);
    $hash = $st->fetchColumn();
    if (!$hash || !password_verify($atual, $hash)) $erro = 'A password atual está incorreta.';
    elseif (strlen($nova) < 8) $erro = 'A nova password deve ter pelo menos 8 caracteres.';
    elseif ($nova !== $conf) $erro = 'A confirmação não coincide com a nova password.';
    else {
        $pdo->prepare('UPDATE utilizadores SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($nova, PASSWORD_DEFAULT), user()['id']]);
        auditar('alterar_password', 'utilizador', (int)user()['id']);
        flash('Password alterada com sucesso.');
        redirect('perfil.php');
    }
}

$st = $pdo->prepare('SELECT * FROM utilizadores WHERE id = ?');
$st->execute([user()['id']]);
$eu = $st->fetch();

$titulo = 'A minha conta';
include __DIR__ . '/includes/header.php';
?>
<?php if ($erro): ?><div class="flash erro"><?= e($erro) ?></div><?php endif; ?>
<div class="card">
  <p><strong><?= e($eu['nome']) ?></strong><br><?= e($eu['email']) ?> · <?= e(PERFIS[$eu['perfil']]) ?></p>
</div>
<?php if ($temTel): ?>
<form method="post" class="card form">
  <h3>O meu telemóvel</h3>
  <?= csrf_field() ?><input type="hidden" name="acao" value="telefone">
  <label>Telemóvel (opcional, aparece na página Contactos)<input name="telefone" maxlength="30" value="<?= e($eu['telefone'] ?? '') ?>" placeholder="Ex.: +351 912 345 678"></label>
  <div class="actions"><button class="btn">Guardar telefone</button></div>
</form>
<?php endif; ?>
<form method="post" class="card form">
  <h3>Alterar password</h3>
  <?= csrf_field() ?>
  <label>Password atual<input type="password" name="atual" required autocomplete="current-password"></label>
  <div class="row">
    <label>Nova password (mín. 8 caracteres)<input type="password" name="nova" required autocomplete="new-password"></label>
    <label>Confirmar nova password<input type="password" name="confirmar" required autocomplete="new-password"></label>
  </div>
  <div class="actions"><button class="btn">Guardar nova password</button></div>
</form>
<?php include __DIR__ . '/includes/footer.php'; ?>
