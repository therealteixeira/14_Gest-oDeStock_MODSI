<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/nota_encomenda.php';
require_login();
$pdo = db();
$gere = pode_gerir_produtos();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$st = $pdo->prepare('SELECT e.*, f.nome AS fornecedor, u.nome AS criador FROM encomendas e
                     JOIN empresas f ON f.id = e.empresa_id JOIN utilizadores u ON u.id = e.criado_por WHERE e.id = ?');
$st->execute([$id]);
$enc = $st->fetch() ?: redirect('encomendas.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $acao = $_POST['acao'] ?? '';

    if ($acao === 'enviar' && $enc['estado'] === 'rascunho' && db_tem_coluna($pdo, 'encomendas', 'data_entrega') && empty($enc['data_entrega'])) {
        require_role(['gestor', 'admin']);
        flash('Indica a data de entrega prevista (Editar) antes de marcar como enviada.', 'erro');
    } elseif ($acao === 'enviar' && $enc['estado'] === 'rascunho') {
        require_role(['gestor', 'admin']);
        $pdo->prepare("UPDATE encomendas SET estado = 'enviada', enviada_em = NOW() WHERE id = ?")->execute([$id]);
        auditar('enviar', 'encomenda', $id);
        $nomeAviso = null; $avisoForn = '';
        try {
            $anexoNota = nota_encomenda_anexo($pdo, 'fornecedor', $id);   // nota de encomenda (PDF)
            $ls = $pdo->prepare('SELECT p.referencia, p.nome, l.quantidade, l.preco_compra FROM encomenda_linhas l JOIN produtos p ON p.id = l.produto_id WHERE l.encomenda_id = ? ORDER BY l.id');
            $ls->execute([$id]);
            $linhasMail = $ls->fetchAll();
            // quem aceitou/enviou a encomenda (contacto para o fornecedor)
            $qa = $pdo->prepare('SELECT nome, email, perfil' . (db_tem_coluna($pdo, 'utilizadores', 'telefone') ? ', telefone' : ', NULL AS telefone') . (db_tem_coluna($pdo, 'utilizadores', 'extensao') ? ', extensao' : ', NULL AS extensao') . ' FROM utilizadores WHERE id = ?');
            $qa->execute([user()['id']]);
            $eu = $qa->fetch() ?: ['nome' => user()['nome'], 'email' => '', 'perfil' => 'gestor', 'telefone' => null, 'extensao' => null];
        } catch (Throwable $e) { $anexoNota = []; $linhasMail = []; $eu = ['nome' => user()['nome'], 'email' => '', 'perfil' => 'gestor', 'telefone' => null, 'extensao' => null]; }

        // 1) Email ao FORNECEDOR: pedido + nota de encomenda; as respostas vão para quem aceitou a encomenda
        try {
            $qf = $pdo->prepare('SELECT nome, email FROM empresas WHERE id = ?'); $qf->execute([$enc['empresa_id']]); $forn = $qf->fetch();
            if ($forn && trim((string)$forn['email']) !== '') {
                $det = []; $tot = 0;
                foreach ($linhasMail as $l) { $det[$l['referencia'] . ' · ' . $l['nome']] = $l['quantidade'] . ' un. × ' . eur($l['preco_compra']); $tot += $l['quantidade'] * $l['preco_compra']; }
                $det['Total'] = eur($tot);
                $det['Entrega em'] = EMPRESA_NOME . ', ' . EMPRESA_MORADA;
                if (!empty($enc['data_entrega'])) $det['Entrega prevista até'] = data_entrega_pt($enc['data_entrega']);
                $contacto = $eu['nome'] . ' (' . PERFIS[$eu['perfil']] . ')' . ($eu['email'] ? ' · ' . $eu['email'] : '')
                    . ($eu['telefone'] ? ' · Tel. ' . $eu['telefone'] : '') . ($eu['extensao'] ? ' · ext. ' . $eu['extensao'] : '');
                $det['Contacto para esclarecimentos'] = $contacto;
                $okF = avisar_endereco($forn['email'], $forn['nome'], 'Pedido de encomenda #' . $id . ' · ' . EMPRESA_NOME,
                    'Novo pedido de encomenda',
                    ['A ' . EMPRESA_NOME . ' efetuou o pedido de encomenda n.º ' . $id . ', cujo detalhe se encontra abaixo.',
                     $anexoNota ? 'Segue em anexo a nota de encomenda, com o detalhe dos artigos e os valores sem e com IVA.' : 'A nota de encomenda será enviada separadamente.'],
                    $det, $anexoNota, 'enc-' . $id . '-fornecedor', $eu['email'] ?: null,
                    'Para qualquer esclarecimento, basta responder a este email: a resposta segue diretamente para ' . $eu['nome'] . ', responsável pela aceitação desta encomenda.');
                $avisoForn = $okF ? " Pedido e nota de encomenda enviados por email ao fornecedor ({$forn['email']})." : ' Não foi possível enviar o email ao fornecedor.';
            } else {
                $avisoForn = ' O fornecedor não tem email registado, por isso não foi enviado o pedido.';
            }
        } catch (Throwable $e) { $avisoForn = ' Não foi possível enviar o email ao fornecedor.'; }

        // 2) Email a quem fez o pedido no armazém
        if (!empty($enc['pedido_por'])) {
            try {
                $prods = array_map(fn($r) => $r['nome'] . ' × ' . $r['quantidade'], $linhasMail);
                $arm = '';
                if (!empty($enc['armazem_pedido_id'])) {
                    $qa2 = $pdo->prepare('SELECT nome FROM armazens WHERE id = ?'); $qa2->execute([$enc['armazem_pedido_id']]); $arm = (string)$qa2->fetchColumn();
                }
                $det = ['Encomenda' => '#' . $id, 'Fornecedor' => $enc['fornecedor'], 'Produtos' => implode(', ', $prods) ?: '—'];
                if (!empty($enc['data_entrega'])) $det['Entrega prevista'] = data_entrega_pt($enc['data_entrega']);
                if ($arm !== '') $det['Armazém do pedido'] = $arm;
                $det['Aceite e enviada por'] = $eu['nome'] . ' (' . PERFIS[$eu['perfil']] . ')';
                $nomeAviso = avisar_utilizador($pdo, (int)$enc['pedido_por'], assunto_encomenda($id, $enc['fornecedor']),
                    'A tua encomenda foi enviada', 'O pedido que fizeste foi tratado: a encomenda a ' . $enc['fornecedor'] . ' já foi enviada. A nota de encomenda segue em anexo. Quando a mercadoria chegar ao armazém, avisa em Movimentos → Entrada de fornecedor.',
                    $det, 'encomenda_ver.php?id=' . $id, 'Ver encomenda', $anexoNota, 'enc-' . $id);
            } catch (Throwable $e) { }
        }
        flash('Encomenda marcada como enviada.' . ($nomeAviso ? " Foi enviado um email a $nomeAviso." : '') . $avisoForn);
    } elseif ($acao === 'cancelar' && in_array($enc['estado'], ['rascunho', 'enviada'], true)) {
        require_role(['gestor', 'admin']);
        $pdo->prepare("UPDATE encomendas SET estado = 'cancelada' WHERE id = ?")->execute([$id]);
        auditar('cancelar', 'encomenda', $id);
        flash('Encomenda cancelada.' . email_cancelamento_encomenda($pdo, 'fornecedor', $id, $enc['estado']));
    } elseif ($acao === 'receber' && $enc['estado'] === 'enviada') {
        require_role(['gestor', 'admin']);   // o armazém só avisa em Movimentos
        $aid = (int)($_POST['armazem_id'] ?? 0); $zid = (int)($_POST['zona_id'] ?? 0);
        try {
            $pdo->beginTransaction();
            validar_local($pdo, $aid, $zid);
            $ls = $pdo->prepare('SELECT * FROM encomenda_linhas WHERE encomenda_id = ?');
            $ls->execute([$id]);
            $total = 0;
            foreach ($ls->fetchAll() as $l) {
                $q = (int)($_POST['recebida'][$l['id']] ?? 0);        // quantidade a receber agora
                if ($q < 0) throw new RuntimeException('Quantidades recebidas inválidas.');
                $ja = (int)($l['quantidade_recebida'] ?? 0);          // já registada pelo armazém em «Movimentos»
                $pdo->prepare('UPDATE encomenda_linhas SET quantidade_recebida = ? WHERE id = ?')->execute([$ja + $q, $l['id']]);
                $total += $ja;
                if ($q > 0) {
                    registar_movimento($pdo, ['produto_id' => $l['produto_id'], 'tipo' => 'entrada', 'quantidade' => $q,
                        'armazem_id' => $aid, 'zona_id' => $zid, 'empresa_id' => $enc['empresa_id'],
                        'motivo' => 'Compra a fornecedor', 'observacoes' => 'Encomenda a fornecedor #' . $id, 'encomenda_id' => $id]);
                    if ($l['preco_compra'] > 0) {
                        $pdo->prepare('UPDATE produtos SET preco_compra = ? WHERE id = ?')->execute([$l['preco_compra'], $l['produto_id']]);
                    }
                    $total += $q;
                }
            }
            if ($total === 0) throw new RuntimeException('Indica pelo menos uma quantidade recebida.');
            $pdo->prepare("UPDATE encomendas SET estado = 'recebida', recebida_em = NOW() WHERE id = ?")->execute([$id]);
            $pdo->commit();
            auditar('receber', 'encomenda', $id, "$total unidades");
            flash("Encomenda recebida: $total unidades entraram em stock.");
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash($ex->getMessage(), 'erro');
        }
    }
    redirect('encomenda_ver.php?id=' . $id);
}

$st = $pdo->prepare('SELECT l.*, p.referencia, p.nome FROM encomenda_linhas l JOIN produtos p ON p.id = l.produto_id WHERE l.encomenda_id = ? ORDER BY l.id');
$st->execute([$id]);
$linhas = $st->fetchAll();
$total = array_sum(array_map(fn($l) => $l['quantidade'] * $l['preco_compra'], $linhas));
$armazens = $pdo->query('SELECT id, nome FROM armazens WHERE ativo = 1 ORDER BY nome')->fetchAll();

$recebe = $gere && $enc['estado'] === 'enviada';
// Armazém de quem avisou que a encomenda chegou (sugestão, pode ser alterada)
$entArm = null; $entPor = null;
if (!empty($enc['entregue_armazem_por'])) {
    $q2 = $pdo->prepare('SELECT nome, armazem_id FROM utilizadores WHERE id = ?'); $q2->execute([$enc['entregue_armazem_por']]);
    $ru = $q2->fetch(); $entPor = $ru['nome'] ?? null;
    // 1.º armazém guardado no aviso; 2.º armazém atual de quem avisou; 3.º armazém do pedido
    $entArm = (int)($enc['armazem_entrega_id'] ?? 0) ?: (int)($ru['armazem_id'] ?? 0) ?: (int)($enc['armazem_pedido_id'] ?? 0) ?: null;
}
// Zona sugerida: a primeira zona ativa do armazém sugerido
$entZona = 0;
if ($entArm) {
    $qz = $pdo->prepare('SELECT id FROM zonas WHERE armazem_id = ? AND ativo = 1 ORDER BY nome LIMIT 1'); $qz->execute([$entArm]);
    $entZona = (int)$qz->fetchColumn();
}
$titulo = 'Encomenda a fornecedor #' . $id;
include __DIR__ . '/includes/header.php';
?>
<div class="card">
  <p><strong><?= e($enc['fornecedor']) ?></strong> · <span class="tag <?= TAG_ENC[$enc['estado']] ?>"><?= ESTADOS_ENC[$enc['estado']] ?></span></p>
  <p class="muted">Criada por <?= e($enc['criador']) ?> em <?= data_pt($enc['criado_em']) ?>
    <?= $enc['enviada_em'] ? ' · enviada em ' . data_pt($enc['enviada_em']) : '' ?>
    <?= $enc['recebida_em'] ? ' · recebida em ' . data_pt($enc['recebida_em']) : '' ?></p>
  <?php if (!empty($enc['data_entrega'])): ?><p>📅 <strong>Entrega prevista:</strong> <?= e(data_entrega_pt($enc['data_entrega'])) ?></p>
  <?php elseif (array_key_exists('data_entrega', $enc) && $enc['estado'] === 'rascunho'): ?><p class="flash erro">Falta a data de entrega prevista: usa «Editar» para a indicar antes de enviar.</p><?php endif; ?>
  <?php if ($enc['notas']): ?><p><?= e($enc['notas']) ?></p><?php endif; ?>
  <?php if (!empty($enc['pedido_por'])):
      $q = $pdo->prepare('SELECT u.nome AS pessoa, a.nome AS armazem FROM utilizadores u LEFT JOIN armazens a ON a.id = ? WHERE u.id = ?');
      $q->execute([$enc['armazem_pedido_id'], $enc['pedido_por']]); $pp = $q->fetch(); if ($pp): ?>
    <p>📢 Pedido do armazém <strong><?= e($pp['armazem'] ?? '—') ?></strong> por <strong><?= e($pp['pessoa']) ?></strong></p>
  <?php endif; endif; ?>
  <?php if (!$gere && $enc['estado'] === 'enviada'): ?>
    <p class="muted">Só podes consultar. Para avisar que a encomenda chegou, usa Movimentos → «Entrada de fornecedor».</p>
  <?php endif; ?>
  <?php if (!empty($enc['entregue_armazem_em']) && $enc['estado'] === 'enviada'): ?>
    <p class="flash">📦 O armazém registou entradas desta encomenda em <?= data_pt($enc['entregue_armazem_em']) ?>. Confirma e fecha em «Receber mercadoria».
      <?php if ($entPor): ?><br>Aviso de <strong><?= e($entPor) ?></strong><?php if ($entArm): foreach ($armazens as $a) if ((int)$a['id'] === $entArm) echo ' · armazém <strong>' . e($a['nome']) . '</strong>'; endif; ?>.<?php endif; ?></p>
  <?php endif; ?>
  <p class="muted">Comprador: <strong><?= e(EMPRESA_NOME) ?></strong> · <?= e(EMPRESA_MORADA) ?> · Tel. <?= e(EMPRESA_TELEFONE) ?></p>
</div>

<form method="post" class="card" id="form-receber">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <table>
    <thead><tr><th>Produto</th><th class="num">Pedido</th><th class="num">Preço</th><th class="num">Subtotal</th>
      <th class="num">Recebido</th></tr></thead>
    <tbody>
    <?php foreach ($linhas as $l): ?>
      <tr><td><?= e($l['referencia']) ?> · <?= e($l['nome']) ?></td><td class="num"><?= $l['quantidade'] ?></td>
          <td class="num"><?= eur($l['preco_compra']) ?></td><td class="num"><?= eur($l['quantidade'] * $l['preco_compra']) ?></td>
          <td class="num"><?php if ($recebe): ?>
              <?php $falta = max(0, (int)$l['quantidade'] - (int)($l['quantidade_recebida'] ?? 0)); ?>
              <?php if ((int)($l['quantidade_recebida'] ?? 0) > 0): ?><small class="muted">já entraram <?= (int)$l['quantidade_recebida'] ?> · </small><?php endif; ?>
              <input class="peq" type="number" min="0" name="recebida[<?= $l['id'] ?>]" value="<?= $falta ?>">
            <?php else: ?><?= $l['quantidade_recebida'] ?? '—' ?><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><td colspan="3" class="num"><strong>Total</strong></td><td class="num"><strong><?= eur($total) ?></strong></td><td></td></tr></tfoot>
  </table>

  <?php if ($recebe): ?>
    <h3>Receber mercadoria</h3>
    <div class="row">
      <label>Armazém<select name="armazem_id" id="armazem_id" required autocomplete="off"><option value="">— escolher —</option>
        <?php foreach ($armazens as $a): ?><option value="<?= $a['id'] ?>" <?= $entArm === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['nome']) ?><?= $entArm === (int)$a['id'] ? ' (indicado pelo armazém)' : '' ?></option><?php endforeach; ?></select></label>
      <label>Zona<select name="zona_id" id="zona_id" required autocomplete="off" data-zona-de="armazem_id" data-selected="<?= $entZona ?>"><option value="">—</option></select></label>
    </div>
    <?= zonas_json($pdo) ?>
    <div class="actions">
      <button class="btn" name="acao" value="receber">Registar receção</button>
  <?php else: ?><div class="actions"><?php endif; ?>
      <?php if ($enc['estado'] !== 'cancelada'): ?>
        <a class="btn ghost" href="nota_encomenda.php?tipo=fornecedor&id=<?= $id ?>" target="_blank">🧾 Nota de encomenda (PDF)</a>
      <?php endif; ?>
      <?php if ($gere && $enc['estado'] === 'rascunho'): ?>
        <a class="btn ghost" href="encomenda_form.php?id=<?= $id ?>">Editar</a>
        <button class="btn" name="acao" value="enviar" data-confirm-btn="Marcar como enviada ao fornecedor?">Marcar como enviada</button>
      <?php endif; ?>
      <?php if ($gere && in_array($enc['estado'], ['rascunho', 'enviada'], true)): ?>
        <button class="btn ghost" name="acao" value="cancelar" formnovalidate data-confirm-btn="Cancelar esta encomenda?">Cancelar encomenda</button>
      <?php endif; ?>
      <a href="encomendas.php">← Voltar</a>
    </div>
</form>
<?php include __DIR__ . '/includes/footer.php'; ?>
