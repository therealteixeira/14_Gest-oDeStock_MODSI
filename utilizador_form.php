<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_role(['admin']);
$pdo = db();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$temExtU = (bool)$pdo->query("SHOW COLUMNS FROM utilizadores LIKE 'extensao'")->fetch();
$temTelU = (bool)$pdo->query("SHOW COLUMNS FROM utilizadores LIKE 'telefone'")->fetch();
$temArm = (bool)$pdo->query("SHOW COLUMNS FROM utilizadores LIKE 'armazem_id'")->fetch();
$u = ['nome' => '', 'email' => '', 'perfil' => 'armazem', 'armazem_id' => null];
if ($id) {
    $st = $pdo->prepare('SELECT * FROM utilizadores WHERE id = ?');
    $st->execute([$id]);
    $u = $st->fetch() ?: redirect('utilizadores.php');
}
$eu = $id === (int)user()['id'];
$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $nome   = trim($_POST['nome'] ?? '');
    $email  = trim($_POST['email'] ?? '');
    $perfil = $eu ? 'admin' : ($_POST['perfil'] ?? '');
    $pass   = $_POST['password'] ?? '';
    $armId  = (int)($_POST['armazem_id'] ?? 0) ?: null;
    $tel    = trim($_POST['telefone'] ?? '') ?: null;
    $ext    = trim($_POST['extensao'] ?? '') ?: null;

    if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $erro = 'Nome e email válidos são obrigatórios.';
    elseif (!isset(PERFIS[$perfil])) $erro = 'Perfil inválido.';
    elseif (!$id && strlen($pass) < 8) $erro = 'A password deve ter pelo menos 8 caracteres.';
    elseif ($pass !== '' && strlen($pass) < 8) $erro = 'A nova password deve ter pelo menos 8 caracteres.';
    else {
        try {
            if ($id) {
                $pdo->prepare('UPDATE utilizadores SET nome=?, email=?, perfil=? WHERE id=?')->execute([$nome, $email, $perfil, $id]);
                if ($temArm) $pdo->prepare('UPDATE utilizadores SET armazem_id=? WHERE id=?')->execute([$armId, $id]);
                if ($temTelU) $pdo->prepare('UPDATE utilizadores SET telefone=? WHERE id=?')->execute([$tel, $id]);
                if ($temExtU) $pdo->prepare('UPDATE utilizadores SET extensao=? WHERE id=?')->execute([$ext, $id]);
                if ($pass !== '') {
                    $pdo->prepare('UPDATE utilizadores SET password_hash=? WHERE id=?')
                        ->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
                }
            } else {
                $pdo->prepare('INSERT INTO utilizadores (nome,email,password_hash,perfil) VALUES (?,?,?,?)')
                    ->execute([$nome, $email, password_hash($pass, PASSWORD_DEFAULT), $perfil]);
                $novoId = (int)$pdo->lastInsertId();
                if ($temArm) $pdo->prepare('UPDATE utilizadores SET armazem_id=? WHERE id=?')->execute([$armId, $novoId]);
                if ($temTelU) $pdo->prepare('UPDATE utilizadores SET telefone=? WHERE id=?')->execute([$tel, $novoId]);
                if ($temExtU) $pdo->prepare('UPDATE utilizadores SET extensao=? WHERE id=?')->execute([$ext, $novoId]);
            }
            auditar($id ? 'editar' : 'criar', 'utilizador', $id ?: (int)$pdo->lastInsertId(), $nome . ' (' . $perfil . ')' . (($id && $pass !== '') ? ' + password redefinida' : ''));
            flash('Utilizador guardado.');
            redirect('utilizadores.php');
        } catch (PDOException $ex) {
            $erro = $ex->getCode() === '23000' ? 'Já existe um utilizador com esse email.' : 'Erro ao guardar.';
        }
    }
    $u = ['nome' => $nome, 'email' => $email, 'perfil' => $perfil, 'armazem_id' => $armId, 'telefone' => $tel, 'extensao' => $ext];
}

$armazensLst = $temArm ? $pdo->query('SELECT id, nome FROM armazens WHERE ativo = 1 ORDER BY nome')->fetchAll() : [];
$titulo = $id ? 'Editar utilizador' : 'Novo utilizador';
include __DIR__ . '/includes/header.php';
?>
<?php if ($erro): ?><div class="flash erro"><?= e($erro) ?></div><?php endif; ?>
<form method="post" class="card form">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <div class="row">
    <label>Nome<input name="nome" required value="<?= e($u['nome']) ?>"></label>
    <label>Email<input type="email" name="email" required value="<?= e($u['email']) ?>"></label>
  </div>
  <div class="row">
    <label>Perfil
      <select name="perfil" <?= $eu ? 'disabled' : '' ?>>
        <?php foreach (PERFIS as $k => $v): ?><option value="<?= $k ?>" <?= $u['perfil'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label><?= $id ? 'Nova password (deixar vazio para manter)' : 'Password' ?>
      <div class="pass"><input type="password" name="password" id="password" autocomplete="new-password" <?= $id ? '' : 'required' ?>>
      <button type="button" class="link" data-toggle-pass="password">Mostrar</button></div>
    </label>
  </div>
  <?php if ($temTelU): ?><div class="row"><label>Telemóvel (opcional)<input name="telefone" maxlength="30" value="<?= e($u['telefone'] ?? '') ?>"></label>
    <?php if ($temExtU): ?><label>Extensão (o fixo é o do armazém)<input name="extensao" maxlength="8" value="<?= e($u['extensao'] ?? '') ?>"></label><?php endif; ?></div><?php endif; ?>
  <?php if ($temArm): ?>
  <div class="row">
    <label>Armazém onde trabalha
      <select name="armazem_id"><option value="">— nenhum —</option>
        <?php foreach ($armazensLst as $a): ?><option value="<?= $a['id'] ?>" <?= (int)($u['armazem_id'] ?? 0) === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['nome']) ?></option><?php endforeach; ?>
      </select>
    </label>
  </div>
  <?php else: ?><p class="muted">Para atribuir armazéns corre <code>sql/utilizadores_armazens.sql</code>.</p><?php endif; ?>
  <div class="actions"><button class="btn">Guardar</button><a href="utilizadores.php">Cancelar</a></div>
</form>
<?php include __DIR__ . '/includes/footer.php'; ?>
