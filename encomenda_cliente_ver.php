<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
$pdo = db();
if (!$pdo->query("SHOW TABLES LIKE 'encomendas_clientes'")->fetch()) {
    flash('Corre primeiro sql/migracao_encomendas_clientes.sql', 'erro');
    redirect('encomendas_clientes.php');
}
$gere = pode_gerir_produtos();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$st = $pdo->prepare('SELECT e.*, c.nome AS cliente, u.nome AS criador FROM encomendas_clientes e
                     JOIN empresas c ON c.id = e.empresa_id JOIN utilizadores u ON u.id = e.criado_por WHERE e.id = ?');
$st->execute([$id]);
$enc = $st->fetch() ?: redirect('encomendas_clientes.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $acao = $_POST['acao'] ?? '';

    if ($acao === 'cancelar' && in_array($enc['estado'], ['rascunho', 'expedida'], true)) {
        require_role(['gestor', 'admin']);
        if ($enc['estado'] === 'expedida') {
            // devolve ao stock o que já tinha saído (para a zona de onde saiu)
            try {
                $pdo->beginTransaction();
                $ms = $pdo->prepare("SELECT * FROM movimentos WHERE encomenda_cliente_id = ? AND tipo = 'saida'");
                $ms->execute([$id]);
                foreach ($ms->fetchAll() as $m) {
                    registar_movimento($pdo, ['produto_id' => $m['produto_id'], 'tipo' => 'entrada', 'quantidade' => $m['quantidade'],
                        'armazem_id' => $m['armazem_id'], 'zona_id' => $m['zona_id'], 'empresa_id' => $enc['empresa_id'],
                        'motivo' => 'Devolução de cliente', 'observacoes' => 'Cancelamento da encomenda de cliente #' . $id,
                        'encomenda_cliente_id' => $id]);
                }
                $pdo->prepare("UPDATE encomendas_clientes SET estado = 'cancelada' WHERE id = ?")->execute([$id]);
                $pdo->commit();
                auditar('cancelar', 'encomenda_cliente', $id, 'stock devolvido');
                flash('Encomenda cancelada e stock devolvido às zonas de origem.' . email_cancelamento_encomenda($pdo, 'cliente', $id, 'expedida'));
            } catch (RuntimeException $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flash($ex->getMessage(), 'erro');
            }
        } else {
            $pdo->prepare("UPDATE encomendas_clientes SET estado = 'cancelada' WHERE id = ?")->execute([$id]);
            auditar('cancelar', 'encomenda_cliente', $id);
            flash('Encomenda cancelada.' . email_cancelamento_encomenda($pdo, 'cliente', $id, 'rascunho'));
        }
    } elseif ($acao === 'expedir' && $enc['estado'] === 'rascunho') {
        require_role(['gestor', 'admin']);
        $aid = (int)($_POST['armazem_id'] ?? 0); $zid = (int)($_POST['zona_id'] ?? 0);
        $infos = [];
        try {
            $pdo->beginTransaction();
            validar_local($pdo, $aid, $zid);
            $ls = $pdo->prepare('SELECT * FROM encomenda_cliente_linhas WHERE encomenda_id = ?');
            $ls->execute([$id]);
            $total = 0;
            foreach ($ls->fetchAll() as $l) {
                $q = (int)($_POST['expedida'][$l['id']] ?? 0);
                if ($q < 0) throw new RuntimeException('Quantidades expedidas inválidas.');
                $pdo->prepare('UPDATE encomenda_cliente_linhas SET quantidade_expedida = ? WHERE id = ?')->execute([$q, $l['id']]);
                if ($q > 0) {
                    $infos[] = registar_movimento($pdo, ['produto_id' => $l['produto_id'], 'tipo' => 'saida', 'quantidade' => $q,
                        'armazem_id' => $aid, 'zona_id' => $zid, 'empresa_id' => $enc['empresa_id'],
                        'motivo' => 'Venda', 'observacoes' => 'Encomenda de cliente #' . $id, 'encomenda_cliente_id' => $id]);
                    $total += $q;
                }
            }
            if ($total === 0) throw new RuntimeException('Indica pelo menos uma quantidade a expedir.');
            $pdo->prepare("UPDATE encomendas_clientes SET estado = 'expedida', expedida_em = NOW() WHERE id = ?")->execute([$id]);
            $pdo->commit();
            foreach ($infos as $inf) avisar_stock_baixo($pdo, $inf);
            auditar('expedir', 'encomenda_cliente', $id, "$total unidades");
            flash("Encomenda expedida: $total unidades saíram do stock.");
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash($ex->getMessage(), 'erro');
        }
    } elseif ($acao === 'entregar' && $enc['estado'] === 'expedida') {
        require_role(['gestor', 'admin']);
        $pdo->prepare("UPDATE encomendas_clientes SET estado = 'entregue', entregue_em = NOW() WHERE id = ?")->execute([$id]);
        auditar('entregar', 'encomenda_cliente', $id);
        flash('Encomenda marcada como entregue.');
    }
    redirect('encomenda_cliente_ver.php?id=' . $id);
}

$st = $pdo->prepare('SELECT l.*, p.referencia, p.nome, p.stock_atual FROM encomenda_cliente_linhas l JOIN produtos p ON p.id = l.produto_id WHERE l.encomenda_id = ? ORDER BY l.id');
$st->execute([$id]);
$linhas = $st->fetchAll();
$total = array_sum(array_map(fn($l) => $l['quantidade'] * $l['preco_venda'], $linhas));
$pend = $gere && $enc['estado'] === 'rascunho';
// Só armazéns/zonas onde existe stock dos produtos da encomenda
$filtroZonas = [];
if ($pend && $linhas) {
    $ids = array_map(fn($l) => (int)$l['produto_id'], $linhas);
    $ref = []; foreach ($linhas as $l) $ref[(int)$l['produto_id']] = $l['referencia'];
    $q = $pdo->query('SELECT produto_id, zona_id, quantidade FROM stock_local WHERE quantidade > 0 AND produto_id IN (' . implode(',', array_unique($ids)) . ')');
    foreach ($q as $r) $filtroZonas[(int)$r['zona_id']][] = $ref[(int)$r['produto_id']] . ': ' . (int)$r['quantidade'] . ' un.';
    foreach ($filtroZonas as $zid => $partes) $filtroZonas[$zid] = implode(', ', $partes);
}
$armazens = $filtroZonas
    ? $pdo->query('SELECT DISTINCT a.id, a.nome FROM armazens a JOIN zonas z ON z.armazem_id = a.id WHERE a.ativo = 1 AND z.id IN (' . implode(',', array_keys($filtroZonas)) . ') ORDER BY a.nome')->fetchAll()
    : [];

$titulo = 'Encomenda de cliente #' . $id;
include __DIR__ . '/includes/header.php';
?>
<div class="card">
  <p><strong><?= e($enc['cliente']) ?></strong> · <span class="tag <?= TAG_ENC_CLI[$enc['estado']] ?>"><?= ESTADOS_ENC_CLI[$enc['estado']] ?></span></p>
  <p class="muted">Criada por <?= e($enc['criador']) ?> em <?= data_pt($enc['criado_em']) ?>
    <?= $enc['expedida_em'] ? ' · expedida em ' . data_pt($enc['expedida_em']) : '' ?>
    <?= $enc['entregue_em'] ? ' · entregue em ' . data_pt($enc['entregue_em']) : '' ?></p>
  <?php if (!empty($enc['data_entrega'])): ?><p>📅 <strong>Entrega prevista:</strong> <?= e(data_entrega_pt($enc['data_entrega'])) ?></p><?php endif; ?>
  <?php if ($enc['notas']): ?><p><?= e($enc['notas']) ?></p><?php endif; ?>
  <p class="muted">Fornecedor: <strong><?= e(EMPRESA_NOME) ?></strong> · <?= e(EMPRESA_MORADA) ?> · Tel. <?= e(EMPRESA_TELEFONE) ?></p>
</div>

<form method="post" class="card" id="form-expedir">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <table>
    <thead><tr><th>Produto</th><th class="num">Pedido</th><th class="num">Preço</th><th class="num">Subtotal</th>
      <?php if ($pend): ?><th class="num">Em stock</th><?php endif; ?><th class="num">Expedido</th></tr></thead>
    <tbody>
    <?php foreach ($linhas as $l): ?>
      <tr><td><?= e($l['referencia']) ?> · <?= e($l['nome']) ?></td><td class="num"><?= $l['quantidade'] ?></td>
          <td class="num"><?= eur($l['preco_venda']) ?></td><td class="num"><?= eur($l['quantidade'] * $l['preco_venda']) ?></td>
          <?php if ($pend): ?><td class="num"><?= (int)$l['stock_atual'] ?><?= $l['stock_atual'] < $l['quantidade'] ? ' ⚠' : '' ?></td><?php endif; ?>
          <td class="num"><?php if ($pend): ?>
              <input class="peq" type="number" min="0" name="expedida[<?= $l['id'] ?>]" value="<?= $l['quantidade'] ?>">
            <?php else: ?><?= $l['quantidade_expedida'] ?? '—' ?><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><td colspan="3" class="num"><strong>Total</strong></td><td class="num"><strong><?= eur($total) ?></strong></td><td></td><?php if ($pend): ?><td></td><?php endif; ?></tr></tfoot>
  </table>

  <?php if ($pend): ?>
    <h3>Expedir mercadoria (sai do stock)</h3>
    <div class="row">
      <label>Armazém de saída (só onde há stock)<select name="armazem_id" id="armazem_id" required><option value="">— escolher —</option>
        <?php foreach ($armazens as $a): ?><option value="<?= $a['id'] ?>"><?= e($a['nome']) ?></option><?php endforeach; ?></select></label>
      <label>Zona<select name="zona_id" id="zona_id" required data-zona-de="armazem_id"><option value="">—</option></select></label>
    </div>
    <?= zonas_json($pdo, $filtroZonas) ?>
    <?php if (!$armazens): ?><p class="flash erro">Nenhum armazém tem stock dos produtos desta encomenda.</p><?php endif; ?>
    <div class="actions">
      <button class="btn" name="acao" value="expedir" data-confirm-btn="Expedir a encomenda? O stock vai ser abatido.">Expedir encomenda</button>
  <?php elseif ($gere && $enc['estado'] === 'expedida'): ?>
    <div class="actions">
      <button class="btn" name="acao" value="entregar" data-confirm-btn="Marcar como entregue ao cliente?">Marcar como entregue</button>
  <?php else: ?><div class="actions"><?php endif; ?>
      <?php if ($enc['estado'] !== 'cancelada'): ?>
        <a class="btn ghost" href="nota_encomenda.php?tipo=cliente&id=<?= $id ?>" target="_blank">🧾 Nota de encomenda (PDF)</a>
      <?php endif; ?>
      <?php if ($gere && $enc['estado'] !== 'cancelada'): ?>
        <a class="btn ghost" href="guia_transporte_cliente.php?id=<?= $id ?>" target="_blank">📄 Guia de transporte (PDF)</a>
      <?php endif; ?>
      <?php if ($gere && $pend): ?>
        <a class="btn ghost" href="encomenda_cliente_form.php?id=<?= $id ?>">Editar</a>
      <?php endif; ?>
      <?php if ($gere && in_array($enc['estado'], ['rascunho', 'expedida'], true)): ?>
        <button class="btn ghost" name="acao" value="cancelar" formnovalidate data-confirm-btn="Cancelar esta encomenda?<?= $enc['estado'] === 'expedida' ? ' O stock expedido volta às zonas de origem.' : '' ?>">Cancelar encomenda</button>
      <?php endif; ?>
      <a href="encomendas_clientes.php">← Voltar</a>
    </div>
</form>
<?php include __DIR__ . '/includes/footer.php'; ?>
