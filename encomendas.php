<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
$pdo = db();
$gere = pode_gerir_produtos();

$temPedidos = (bool)$pdo->query("SHOW TABLES LIKE 'pedidos_compra'")->fetch();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $temPedidos && isset($_POST['pedido_id'])) {
    csrf_check();
    require_role(['gestor', 'admin']);
    $pid = (int)$_POST['pedido_id'];
    $st = $pdo->prepare("SELECT pc.*, p.preco_compra, p.fornecedor_id FROM pedidos_compra pc JOIN produtos p ON p.id = pc.produto_id WHERE pc.id = ? AND pc.estado = 'pendente'");
    $st->execute([$pid]);
    $pc = $st->fetch() ?: redirect('encomendas.php');
    if (($_POST['acao'] ?? '') === 'descartar') {
        $pdo->prepare("UPDATE pedidos_compra SET estado='descartado', tratado_por=?, tratado_em=NOW() WHERE id=?")->execute([user()['id'], $pid]);
        auditar('descartar', 'pedido_compra', $pid);
        flash('Pedido descartado.');
        redirect('encomendas.php');
    }
    $fid = (int)($pc['empresa_id'] ?: $pc['fornecedor_id']);
    if (!$fid) { flash('Este produto não tem fornecedor. Define-o no produto ou cria a encomenda manualmente.', 'erro'); redirect('encomenda_form.php'); }
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO encomendas (empresa_id, criado_por, notas) VALUES (?,?,?)')->execute([$fid, user()['id'], 'Pedido do armazém #' . $pid]);
    $eid = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO encomenda_linhas (encomenda_id, produto_id, quantidade, preco_compra) VALUES (?,?,?,?)')->execute([$eid, $pc['produto_id'], $pc['quantidade'], $pc['preco_compra']]);
    $pdo->prepare("UPDATE pedidos_compra SET estado='encomendado', tratado_por=?, tratado_em=NOW(), encomenda_id=? WHERE id=?")->execute([user()['id'], $eid, $pid]);
    $pdo->commit();
    auditar('criar', 'encomenda', $eid, 'a partir do pedido do armazém #' . $pid);
    flash('Encomenda criada em rascunho a partir do pedido do armazém.');
    redirect('encomenda_ver.php?id=' . $eid);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    require_role(['gestor', 'admin']);
    $fid = (int)($_POST['empresa_id'] ?? 0);
    $linhas = $fid ? sugestoes_reposicao($pdo, $fid) : [];
    if (!$linhas) {
        flash('Não há produtos a repor para esse fornecedor.', 'erro');
        redirect('encomendas.php');
    }
    $pdo->beginTransaction();
    $pdo->prepare("INSERT INTO encomendas (empresa_id, criado_por, notas) VALUES (?, ?, 'Criada a partir da reposição sugerida')")
        ->execute([$fid, user()['id']]);
    $eid = (int)$pdo->lastInsertId();
    $ins = $pdo->prepare('INSERT INTO encomenda_linhas (encomenda_id, produto_id, quantidade, preco_compra) VALUES (?,?,?,?)');
    foreach ($linhas as $l) $ins->execute([$eid, $l['id'], $l['sugerido'], $l['preco_compra']]);
    $pdo->commit();
    auditar('criar', 'encomenda', $eid, count($linhas) . ' linhas (reposição sugerida)');
    flash('Encomenda criada em rascunho. Revê as quantidades antes de a enviar.');
    redirect('encomenda_ver.php?id=' . $eid);
}

$pedidos = $temPedidos ? $pdo->query("SELECT pc.*, p.referencia, p.nome, u.nome AS pedinte, f.nome AS fornecedor
    FROM pedidos_compra pc JOIN produtos p ON p.id = pc.produto_id JOIN utilizadores u ON u.id = pc.criado_por
    LEFT JOIN empresas f ON f.id = COALESCE(pc.empresa_id, p.fornecedor_id) WHERE pc.estado = 'pendente' ORDER BY pc.id")->fetchAll() : [];
$sug = sugestoes_reposicao($pdo);
$porForn = [];
foreach ($sug as $s) $porForn[$s['fornecedor_id'] ?? 0][] = $s;

$estF = $_GET['estado'] ?? '';
$where = isset(ESTADOS_ENC[$estF]) ? 'WHERE e.estado = ?' : '';
$cnt = $pdo->prepare("SELECT COUNT(*) FROM encomendas e $where");
$cnt->execute($where ? [$estF] : []);
[$pagina, $paginas, $off] = paginar((int)$cnt->fetchColumn(), 15);
$temPed = (bool)$pdo->query("SHOW COLUMNS FROM encomendas LIKE 'armazem_pedido_id'")->fetch();
$st = $pdo->prepare("SELECT e.*, f.nome AS fornecedor, u.nome AS criador,
                            " . ($temPed ? "(SELECT a.nome FROM armazens a WHERE a.id = e.armazem_pedido_id) AS arm_pedido, (SELECT p.nome FROM utilizadores p WHERE p.id = e.pedido_por) AS pessoa_pedido," : "NULL AS arm_pedido, NULL AS pessoa_pedido,") . "
                            (SELECT COUNT(*) FROM encomenda_linhas l WHERE l.encomenda_id = e.id) AS n_linhas,
                            (SELECT COALESCE(SUM(l.quantidade * l.preco_compra),0) FROM encomenda_linhas l WHERE l.encomenda_id = e.id) AS total
                     FROM encomendas e JOIN empresas f ON f.id = e.empresa_id JOIN utilizadores u ON u.id = e.criado_por
                     $where ORDER BY e.id DESC LIMIT 15 OFFSET " . (int)$off);
$st->execute($where ? [$estF] : []);
$encs = $st->fetchAll();

$titulo = 'Encomendas a fornecedor';
include __DIR__ . '/includes/header.php';
?>
<?php if ($pedidos): ?>
<section class="card">
  <h3>📢 Pedidos do armazém (<?= count($pedidos) ?>)</h3>
  <table>
    <thead><tr><th>Produto</th><th class="num">Qtd.</th><th>Fornecedor</th><th>Pedido por</th><th>Quando</th><th>Notas</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($pedidos as $pc): ?>
      <tr><td><?= e($pc['referencia']) ?> · <?= e($pc['nome']) ?></td><td class="num"><strong><?= (int)$pc['quantidade'] ?></strong></td>
          <td><?= e($pc['fornecedor'] ?? '—') ?></td><td><?= e($pc['pedinte']) ?></td><td><?= data_pt($pc['criado_em']) ?></td><td><?= e($pc['notas']) ?></td>
          <td class="acoes"><?php if ($gere): ?>
            <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="pedido_id" value="<?= (int)$pc['id'] ?>">
              <button class="btn ghost" name="acao" value="encomendar">Criar encomenda</button>
              <button class="link" name="acao" value="descartar" data-confirm-btn="Descartar este pedido?">Descartar</button></form>
          <?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
<section class="card">
  <h3>Reposição sugerida</h3>
  <?php if (!$porForn): ?><p class="muted">Nenhum produto precisa de reposição neste momento. 🎉</p><?php endif; ?>
  <?php foreach ($porForn as $fid => $itens): ?>
    <div class="card-head">
      <strong><?= $fid ? e($itens[0]['fornecedor']) : 'Sem fornecedor habitual' ?></strong>
      <?php if ($gere && $fid): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="empresa_id" value="<?= (int)$fid ?>"><button class="btn ghost">Criar encomenda</button></form>
      <?php elseif ($gere): ?><small class="muted">Define o fornecedor ao editar o produto.</small><?php endif; ?>
    </div>
    <table>
      <thead><tr><th>Produto</th><th class="num">Stock</th><th class="num">Mín.</th><th class="num">Já encomendado</th><th class="num">Sugerido</th></tr></thead>
      <tbody>
      <?php foreach ($itens as $i): ?>
        <tr><td><?= e($i['referencia']) ?> · <?= e($i['nome']) ?></td><td class="num"><?= $i['stock_atual'] ?></td>
            <td class="num"><?= $i['stock_minimo'] ?></td><td class="num"><?= $i['pendente'] ?></td><td class="num"><strong><?= $i['sugerido'] ?></strong></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table><br>
  <?php endforeach; ?>
</section>

<form method="get" class="toolbar">
  <select name="estado" onchange="this.form.submit()"><option value="">Todos os estados</option>
    <?php foreach (ESTADOS_ENC as $k => $v): ?><option value="<?= $k ?>" <?= $estF === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
  </select>
  <?php if ($gere): ?><a class="btn" href="encomenda_form.php">+ Nova encomenda a fornecedor</a><?php endif; ?>
</form>
<div class="card table-wrap">
<table>
  <thead><tr><th>Nº</th><th>Fornecedor</th><th>Estado</th><th class="num">Linhas</th><th class="num">Total</th><th>Criada</th><th>Entrega prevista</th><th>Por</th><th>Pedido do armazém</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($encs as $e): ?>
    <tr><td>#<?= $e['id'] ?></td><td><?= e($e['fornecedor']) ?></td>
        <td><span class="tag <?= TAG_ENC[$e['estado']] ?>"><?= ESTADOS_ENC[$e['estado']] ?></span><?php if (!empty($e['entregue_armazem_em']) && $e['estado'] === 'enviada'): ?> <span class="tag ok">📦 chegou ao armazém</span><?php endif; ?></td>
        <td class="num"><?= $e['n_linhas'] ?></td><td class="num"><?= eur($e['total']) ?></td>
        <td><?= data_pt($e['criado_em']) ?></td><td><?= !empty($e['data_entrega']) ? e(date('d/m/Y', strtotime($e['data_entrega']))) : '—' ?></td><td><?= e($e['criador']) ?></td>
        <td><?= $e['pessoa_pedido'] ? e($e['pessoa_pedido']) . ($e['arm_pedido'] ? ' · ' . e($e['arm_pedido']) : '') : '—' ?></td>
        <td class="acoes"><a href="encomenda_ver.php?id=<?= $e['id'] ?>">Abrir</a><?php if ($e['estado'] !== 'cancelada'): ?> <a href="nota_encomenda.php?tipo=fornecedor&id=<?= $e['id'] ?>" target="_blank" title="Nota de encomenda (PDF)">🧾 Nota</a><?php endif; ?></td></tr>
  <?php endforeach; if (!$encs): ?><tr><td colspan="10" class="muted">Ainda não há encomendas.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?= render_paginacao($pagina, $paginas) ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
