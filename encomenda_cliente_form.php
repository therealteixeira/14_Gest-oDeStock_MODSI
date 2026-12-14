<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_role(['gestor', 'admin']);
$pdo = db();

if (!db()->query("SHOW TABLES LIKE 'encomendas_clientes'")->fetch()) { flash('Corre primeiro sql/migracao_encomendas_clientes.sql', 'erro'); redirect('encomendas_clientes.php'); }
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$enc = ['empresa_id' => '', 'notas' => ''];
$linhas = [];
if ($id) {
    $st = $pdo->prepare("SELECT * FROM encomendas_clientes WHERE id = ? AND estado = 'rascunho'");
    $st->execute([$id]);
    $enc = $st->fetch() ?: redirect('encomenda_cliente_ver.php?id=' . $id);
    $st = $pdo->prepare('SELECT produto_id, quantidade, preco_venda FROM encomenda_cliente_linhas WHERE encomenda_id = ? ORDER BY id');
    $st->execute([$id]);
    $linhas = $st->fetchAll();
}
$clientes = $pdo->query("SELECT id, nome FROM empresas WHERE ativo = 1 AND tipo IN ('cliente','ambos') ORDER BY nome")->fetchAll();
$produtos = $pdo->query('SELECT id, referencia, nome, preco_unit, stock_atual FROM produtos WHERE ativo = 1 ORDER BY nome')->fetchAll();
$erro = '';
$temData = db_tem_coluna($pdo, 'encomendas_clientes', 'data_entrega');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $fid   = (int)($_POST['empresa_id'] ?? 0);
    $notas = trim($_POST['notas'] ?? '');
    $dataEnt = trim($_POST['data_entrega'] ?? '');
    $linhas = [];
    foreach (($_POST['produto_id'] ?? []) as $i => $pid) {
        $pid = (int)$pid; $q = (int)($_POST['quantidade'][$i] ?? 0);
        $pr = (float)str_replace(',', '.', $_POST['preco'][$i] ?? '0');
        if ($pid > 0 && $q > 0) $linhas[] = ['produto_id' => $pid, 'quantidade' => $q, 'preco_venda' => max(0, $pr)];
    }
    $enc['empresa_id'] = $fid; $enc['notas'] = $notas; $enc['data_entrega'] = $dataEnt;
    if (!$fid) $erro = 'Escolhe o cliente.';
    elseif (!$linhas) $erro = 'Adiciona pelo menos um produto com quantidade.';
    elseif ($temData && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataEnt) || !strtotime($dataEnt))) $erro = 'Indica a data de entrega prevista.';
    elseif ($temData && $dataEnt < date('Y-m-d')) $erro = 'A data de entrega não pode ser anterior a hoje.';
    else {
        $pdo->beginTransaction();
        if ($id) {
            $pdo->prepare('UPDATE encomendas_clientes SET empresa_id = ?, notas = ? WHERE id = ?')->execute([$fid, $notas ?: null, $id]);
            $pdo->prepare('DELETE FROM encomenda_cliente_linhas WHERE encomenda_id = ?')->execute([$id]);
            $eid = $id;
        } else {
            $pdo->prepare('INSERT INTO encomendas_clientes (empresa_id, criado_por, notas) VALUES (?,?,?)')->execute([$fid, user()['id'], $notas ?: null]);
            $eid = (int)$pdo->lastInsertId();
        }
        $ins = $pdo->prepare('INSERT INTO encomenda_cliente_linhas (encomenda_id, produto_id, quantidade, preco_venda) VALUES (?,?,?,?)');
        foreach ($linhas as $l) $ins->execute([$eid, $l['produto_id'], $l['quantidade'], $l['preco_venda']]);
        if ($temData) $pdo->prepare('UPDATE encomendas_clientes SET data_entrega = ? WHERE id = ?')->execute([$dataEnt, $eid]);
        $pdo->commit();
        auditar($id ? 'editar' : 'criar', 'encomenda_cliente', $eid, count($linhas) . ' linhas');
        flash('Encomenda de cliente guardada.' . ($id ? '' : email_encomenda_cliente($pdo, $eid)));   // o email só vai quando a encomenda é nova
        redirect('encomenda_cliente_ver.php?id=' . $eid);
    }
}
if (!$linhas) $linhas = [['produto_id' => '', 'quantidade' => '', 'preco_venda' => '']];

$titulo = $id ? 'Editar encomenda de cliente #' . $id : 'Nova encomenda de cliente';
include __DIR__ . '/includes/header.php';
?>
<?php if ($erro): ?><div class="flash erro"><?= e($erro) ?></div><?php endif; ?>
<form method="post" class="card form" id="form-enc">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <div class="row">
    <label>Cliente
      <select name="empresa_id" required><option value="">— escolher —</option>
        <?php foreach ($clientes as $c): ?><option value="<?= $c['id'] ?>" <?= (int)$enc['empresa_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nome']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Notas<input name="notas" maxlength="255" value="<?= e($enc['notas']) ?>"></label>
    <?php if ($temData): ?><label>Data de entrega prevista<input type="date" name="data_entrega" required min="<?= date('Y-m-d') ?>" value="<?= e($enc['data_entrega'] ?? '') ?>"></label><?php endif; ?>
  </div>
  <h3>Produtos</h3>
  <div id="linhas">
  <?php foreach ($linhas as $l): ?>
    <div class="row linha">
      <label>Produto
        <select name="produto_id[]" class="sel-prod"><option value="">— escolher —</option>
          <?php foreach ($produtos as $p): ?>
            <option value="<?= $p['id'] ?>" data-preco="<?= e($p['preco_unit']) ?>" <?= (int)$l['produto_id'] === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['referencia'] . ' · ' . $p['nome'] . ' (stock ' . $p['stock_atual'] . ')') ?></option>
          <?php endforeach; ?>
        </select></label>
      <label>Quantidade<input type="number" min="1" name="quantidade[]" value="<?= e($l['quantidade']) ?>"></label>
      <label>Preço de venda (€)<input name="preco[]" inputmode="decimal" value="<?= e($l['preco_venda']) ?>"></label>
      <button type="button" class="link rem-linha" title="Remover">✕</button>
    </div>
  <?php endforeach; ?>
  </div>
  <p><button type="button" class="btn ghost" id="add-linha">+ Adicionar produto</button></p>
  <div class="actions"><button class="btn">Guardar rascunho</button><a href="encomendas_clientes.php">Cancelar</a></div>
</form>
<?php include __DIR__ . '/includes/footer.php'; ?>
