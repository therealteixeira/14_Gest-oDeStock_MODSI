<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
$pdo = db();
$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM produtos WHERE id = ?');
$st->execute([$id]);
$p = $st->fetch() ?: redirect('produtos.php');

$st = $pdo->prepare('SELECT a.nome AS armazem, z.nome AS zona, s.quantidade
                     FROM stock_local s JOIN armazens a ON a.id = s.armazem_id JOIN zonas z ON z.id = s.zona_id
                     WHERE s.produto_id = ? AND s.quantidade <> 0 ORDER BY a.nome, z.nome');
$st->execute([$id]);
$locais = $st->fetchAll();
$soma = array_sum(array_column($locais, 'quantidade'));

$titulo = 'Stock por localização';
include __DIR__ . '/includes/header.php';
?>
<p><strong><?= e($p['referencia']) ?></strong> · <?= e($p['nome']) ?> — total: <strong><?= (int)$p['stock_atual'] ?></strong> un.</p>
<div class="card table-wrap">
<table>
  <thead><tr><th>Armazém</th><th>Zona</th><th class="num">Quantidade</th></tr></thead>
  <tbody>
  <?php foreach ($locais as $l): ?>
    <tr><td><?= e($l['armazem']) ?></td><td><?= e($l['zona']) ?></td><td class="num"><?= (int)$l['quantidade'] ?></td></tr>
  <?php endforeach; if (!$locais): ?><tr><td colspan="3" class="muted">Este produto não tem stock em nenhuma zona.</td></tr><?php endif; ?>
  </tbody>
  <?php if ((int)$p['stock_atual'] !== (int)$soma): ?>
  <tfoot><tr><td colspan="3" class="muted">Diferença face ao total: <?= (int)$p['stock_atual'] - (int)$soma ?> un. sem localização (corrige-a numa contagem).</td></tr></tfoot>
  <?php endif; ?>
</table>
</div>
<p><a href="produtos.php">← Voltar ao inventário</a></p>
<?php include __DIR__ . '/includes/footer.php'; ?>
