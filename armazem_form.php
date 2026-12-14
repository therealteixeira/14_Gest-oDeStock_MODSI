<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_role(['gestor', 'admin']);
$pdo = db();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM armazens WHERE id = ?');
$st->execute([$id]);
$arm = $st->fetch() ?: redirect('armazens.php');
$erro = '';
$temTel = (bool)$pdo->query("SHOW COLUMNS FROM armazens LIKE 'telefone'")->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $nome = trim($_POST['nome'] ?? '');
    $extra = (int)($_POST['mais_zonas'] ?? 0);
    if ($nome === '') $erro = 'O nome é obrigatório.';
    elseif ($extra < 0 || $extra > 100) $erro = 'Indica entre 0 e 100 zonas a acrescentar.';
    else {
        try {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE armazens SET nome = ?, morada = ? WHERE id = ?')->execute([$nome, trim($_POST['morada'] ?? '') ?: null, $id]);
            if ($temTel) $pdo->prepare('UPDATE armazens SET telefone = ? WHERE id = ?')->execute([trim($_POST['telefone'] ?? '') ?: null, $id]);
            if ($extra > 0) gerar_zonas($pdo, $id, $extra);
            $pdo->commit();
            auditar('editar', 'armazem', $id, $nome . ($extra ? " (+$extra zonas)" : ''));
            flash('Armazém guardado' . ($extra ? " (+$extra zonas)." : '.'));
            redirect('armazens.php');
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $erro = $ex->getCode() === '23000' ? 'Já existe um armazém com esse nome.' : 'Erro ao guardar.';
        }
    }
    $arm['nome'] = $nome; $arm['morada'] = trim($_POST['morada'] ?? ''); $arm['telefone'] = trim($_POST['telefone'] ?? '');
}
$titulo = 'Editar armazém';
include __DIR__ . '/includes/header.php';
?>
<?php if ($erro): ?><div class="flash erro"><?= e($erro) ?></div><?php endif; ?>
<form method="post" class="card form">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <div class="row">
    <label>Nome do armazém<input name="nome" required maxlength="100" value="<?= e($arm['nome']) ?>"></label>
    <label>Acrescentar zonas<input type="number" name="mais_zonas" min="0" max="100" value="0">
      <small class="muted">Continua a numeração (Z5, Z6…). Para renomear uma zona, usa "Editar" na lista.</small></label>
  </div>
  <div class="row">
    <label>Morada<input name="morada" maxlength="200" value="<?= e($arm['morada'] ?? '') ?>"></label>
    <?php if ($temTel): ?><label>Telefone<input name="telefone" maxlength="30" value="<?= e($arm['telefone'] ?? '') ?>"></label><?php endif; ?>
  </div>
  <div class="actions"><button class="btn">Guardar</button><a href="armazens.php">Cancelar</a></div>
</form>
<?php include __DIR__ . '/includes/footer.php'; ?>
