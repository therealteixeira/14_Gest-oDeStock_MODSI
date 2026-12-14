<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
$pdo = db();
$gere = pode_gerir_produtos();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    require_role(['gestor', 'admin']);
    $pdo->prepare('UPDATE empresas SET ativo = 1 - ativo WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
    auditar('alternar_estado', 'empresa', (int)($_POST['id'] ?? 0));
    flash('Estado da empresa atualizado.');
    redirect('empresas.php');
}

$empresas = $pdo->query('SELECT * FROM empresas ORDER BY ativo DESC, nome')->fetchAll();
$rotulo = ['fornecedor' => 'Fornecedor', 'cliente' => 'Cliente', 'ambos' => 'Fornecedor e cliente'];

$titulo = 'Empresas';
include __DIR__ . '/includes/header.php';
?>
<div class="toolbar">
  <input type="search" id="filtro" placeholder="Pesquisar por nome, NIF, contacto ou localidade…">
  <?php if ($gere): ?><a class="btn" href="empresa_form.php">+ Nova empresa</a><?php endif; ?>
</div>
<div class="card table-wrap">
<table id="tabela">
  <thead><tr><th>Empresa</th><th>NIF</th><th>Tipo</th><th>Contacto</th><th>Localidade</th><th>Estado</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($empresas as $m): ?>
    <tr class="<?= $m['ativo'] ? '' : 'inativo' ?>">
      <td><strong><?= e($m['nome']) ?></strong><br><small class="muted"><?= e($m['morada']) ?><?= $m['codigo_postal'] ? ', ' . e($m['codigo_postal']) : '' ?></small></td>
      <td><?= e($m['nif'] ?? '—') ?></td>
      <td><?= e($rotulo[$m['tipo']]) ?></td>
      <td><?= e($m['contacto']) ?><br><small class="muted"><?= e($m['email']) ?><?= $m['telefone'] ? ' · ' . e($m['telefone']) : '' ?></small></td>
      <td><?= e($m['localidade']) ?></td>
      <td><span class="tag <?= $m['ativo'] ? 'ok' : 'bad' ?>"><?= $m['ativo'] ? 'Ativa' : 'Desativada' ?></span></td>
      <td class="acoes">
        <?php if ($gere): ?>
          <a href="empresa_form.php?id=<?= $m['id'] ?>">Editar</a>
          <form method="post" data-confirm="<?= $m['ativo'] ? 'Desativar esta empresa?' : 'Reativar esta empresa?' ?>">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= $m['id'] ?>">
            <button class="link"><?= $m['ativo'] ? 'Desativar' : 'Reativar' ?></button>
          </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; if (!$empresas): ?><tr><td colspan="7" class="muted">Ainda não há empresas.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
