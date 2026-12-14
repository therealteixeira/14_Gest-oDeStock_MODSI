<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_role(['gestor', 'admin']);
$pdo = db();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT z.*, a.nome AS armazem FROM zonas z JOIN armazens a ON a.id = z.armazem_id WHERE z.id = ?');
$st->execute([$id]);
$zona = $st->fetch() ?: redirect('armazens.php');
$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $nome = trim($_POST['nome'] ?? '');
    $desc = trim($_POST['descricao'] ?? '');
    if ($nome === '') $erro = 'O nome é obrigatório.';
    else {
        try {
            $pdo->prepare('UPDATE zonas SET nome = ?, descricao = ? WHERE id = ?')->execute([$nome, $desc ?: null, $id]);
            auditar('editar', 'zona', $id, $nome);
            flash('Zona guardada.');
            redirect('armazens.php');
        } catch (PDOException $ex) {
            $erro = $ex->getCode() === '23000' ? 'Já existe uma zona com esse nome neste armazém.' : 'Erro ao guardar.';
        }
    }
    $zona['nome'] = $nome; $zona['descricao'] = $desc;
}
$titulo = 'Editar zona';
include __DIR__ . '/includes/header.php';
?>
<?php if ($erro): ?><div class="flash erro"><?= e($erro) ?></div><?php endif; ?>
<form method="post" class="card form">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <p class="muted">Armazém: <strong><?= e($zona['armazem']) ?></strong></p>
  <div class="row">
    <label>Nome da zona<input name="nome" required maxlength="80" value="<?= e($zona['nome']) ?>"></label>
    <label>Descrição<input name="descricao" maxlength="200" value="<?= e($zona['descricao']) ?>"></label>
  </div>
  <div class="actions"><button class="btn">Guardar</button><a href="armazens.php">Cancelar</a></div>
</form>
<?php include __DIR__ . '/includes/footer.php'; ?>
