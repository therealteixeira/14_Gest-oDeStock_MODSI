<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_role(['admin']);
$pdo = db();

$q = trim($_GET['q'] ?? '');
$ent = $_GET['entidade'] ?? '';
$where = ['1=1']; $par = [];
if ($q !== '') {
    $where[] = '(utilizador_nome LIKE ? OR acao LIKE ? OR detalhes LIKE ?)';
    array_push($par, "%$q%", "%$q%", "%$q%");
}
if ($ent !== '') { $where[] = 'entidade = ?'; $par[] = $ent; }
$W = implode(' AND ', $where);

$cnt = $pdo->prepare("SELECT COUNT(*) FROM auditoria WHERE $W");
$cnt->execute($par);
[$pagina, $paginas, $off] = paginar((int)$cnt->fetchColumn(), 30);
$st = $pdo->prepare("SELECT * FROM auditoria WHERE $W ORDER BY id DESC LIMIT 30 OFFSET " . (int)$off);
$st->execute($par);
$regs = $st->fetchAll();
$entidades = $pdo->query('SELECT DISTINCT entidade FROM auditoria ORDER BY entidade')->fetchAll(PDO::FETCH_COLUMN);

$titulo = 'Registo de auditoria';
include __DIR__ . '/includes/header.php';
?>
<form method="get" class="toolbar wrap">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Utilizador, ação ou detalhes…">
  <select name="entidade"><option value="">Todas as entidades</option>
    <?php foreach ($entidades as $en): ?><option <?= $ent === $en ? 'selected' : '' ?>><?= e($en) ?></option><?php endforeach; ?>
  </select>
  <button class="btn ghost">Filtrar</button>
</form>
<div class="card table-wrap">
<table>
  <thead><tr><th>Data</th><th>Utilizador</th><th>Ação</th><th>Entidade</th><th>Detalhes</th><th>IP</th></tr></thead>
  <tbody>
  <?php foreach ($regs as $r): ?>
    <tr><td><?= data_pt($r['criado_em']) ?></td><td><?= e($r['utilizador_nome'] ?? '—') ?></td>
        <td><span class="tag info"><?= e($r['acao']) ?></span></td>
        <td><?= e($r['entidade']) ?><?= $r['entidade_id'] ? ' #' . (int)$r['entidade_id'] : '' ?></td>
        <td><?= e($r['detalhes']) ?></td><td><small class="muted"><?= e($r['ip']) ?></small></td></tr>
  <?php endforeach; if (!$regs): ?><tr><td colspan="6" class="muted">Sem registos.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?= render_paginacao($pagina, $paginas) ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
