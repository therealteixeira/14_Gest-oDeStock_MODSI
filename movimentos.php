<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
$pdo = db();
$regista = in_array(user()['perfil'], ['armazem', 'gestor', 'admin'], true);
$exporta = pode_gerir_produtos();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    require_role(['armazem', 'gestor', 'admin']);
    $tipo = $_POST['tipo'] ?? 'entrada';
    try {
        if (!in_array($tipo, ['entrada', 'saida', 'transferencia', 'entrada_fornecedor', 'pedido_fornecedor'], true)) throw new RuntimeException('Tipo inválido.');
        $motivo = trim($_POST['motivo'] ?? '');
        $pid = (int)($_POST['produto_id'] ?? 0); $qtd = (int)($_POST['quantidade'] ?? 0);
        $obs = trim($_POST['observacoes'] ?? '');
        $empId = (int)($_POST['empresa_id'] ?? 0);
        $quem = user()['nome'];

        if ($tipo === 'entrada_fornecedor') {
            // Só avisa: quem trata das encomendas dá a entrada em «Enc. a fornecedor»
            $eid = (int)($_POST['encomenda_id'] ?? 0);
            $es = $pdo->prepare("SELECT e.id, f.nome AS fornecedor, (SELECT produto_id FROM encomenda_linhas WHERE encomenda_id = e.id ORDER BY id LIMIT 1) AS produto_id
                                 FROM encomendas e JOIN empresas f ON f.id = e.empresa_id WHERE e.id = ? AND e.estado = 'enviada'");
            $es->execute([$eid]);
            $enc = $es->fetch() ?: throw new RuntimeException('Escolhe uma encomenda ainda não entregue.');
            try {
                $pdo->prepare('UPDATE encomendas SET entregue_armazem_em = NOW(), entregue_armazem_por = ? WHERE id = ?')->execute([user()['id'], $eid]);
                try {   
                    $ma = $pdo->prepare('SELECT armazem_id FROM utilizadores WHERE id = ?'); $ma->execute([user()['id']]);
                    $pdo->prepare('UPDATE encomendas SET armazem_entrega_id = ? WHERE id = ?')->execute([$ma->fetchColumn() ?: null, $eid]);
                } catch (Throwable $e2) { }
            } catch (Throwable $e) { throw new RuntimeException('Falta correr sql/migracao_pedidos_compra.sql'); }
            auditar('notificar', 'encomenda', $eid, 'entregue no armazém');
            nota_armazem($pdo, (int)$enc['produto_id'], 'Encomenda entregue no armazém',
                "$quem avisou que a encomenda #$eid ({$enc['fornecedor']}) foi entregue no armazém" . ($obs !== '' ? " — $obs" : '') . '. Falta dar entrada em «Enc. a fornecedor».',
                'encomenda_ver.php?id=' . $eid, ['Encomenda' => '#' . $eid, 'Fornecedor' => $enc['fornecedor'], 'Avisado por' => $quem],
                ['assunto' => assunto_encomenda($eid, $enc['fornecedor']), 'ref' => 'enc-' . $eid]);
            flash("Aviso enviado: encomenda #$eid entregue no armazém. O gestor/admin vai dar a entrada.");
            redirect('movimentos.php');
        }

        if ($tipo === 'pedido_fornecedor') {
            // Cria uma encomenda a fornecedor em rascunho (editável) e avisa
            if ($qtd <= 0) throw new RuntimeException('Quantidade inválida.');
            $pp = $pdo->prepare('SELECT nome, preco_compra FROM produtos WHERE id = ? AND ativo = 1');
            $pp->execute([$pid]);
            $prod = $pp->fetch() ?: throw new RuntimeException('Produto inválido ou desativado.');
            $c = $pdo->prepare("SELECT nome FROM empresas WHERE id = ? AND ativo = 1 AND tipo IN ('fornecedor','ambos')");
            $c->execute([$empId]);
            $nomeForn = $c->fetchColumn();
            if (!$nomeForn) throw new RuntimeException('Escolhe o fornecedor.');
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO encomendas (empresa_id, criado_por, notas) VALUES (?,?,?)')
                ->execute([$empId, user()['id'], mb_substr('Pedido do armazém (' . $quem . ')' . ($obs !== '' ? ' — ' . $obs : ''), 0, 255)]);
            $eid = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO encomenda_linhas (encomenda_id, produto_id, quantidade, preco_compra) VALUES (?,?,?,?)')
                ->execute([$eid, $pid, $qtd, $prod['preco_compra']]);
            $meuArm = null;
            try {
                $q = $pdo->prepare('SELECT u.armazem_id, a.nome FROM utilizadores u LEFT JOIN armazens a ON a.id = u.armazem_id WHERE u.id = ?');
                $q->execute([user()['id']]);
                [$meuArm, $meuArmNome] = array_values($q->fetch(PDO::FETCH_NUM) ?: [null, null]);
                $pdo->prepare('UPDATE encomendas SET armazem_pedido_id = ?, pedido_por = ? WHERE id = ?')->execute([$meuArm, user()['id'], $eid]);
            } catch (Throwable $e) { $meuArmNome = null; }
            $pdo->commit();
            auditar('criar', 'encomenda', $eid, 'pedido do armazém: ' . $prod['nome'] . ' × ' . $qtd);
            nota_armazem($pdo, $pid, 'Pedido a fornecedor: ' . $prod['nome'], "$quem" . ($meuArmNome ? " ($meuArmNome)" : '') . " pediu {$prod['nome']} × $qtd: encomenda #$eid criada em rascunho em «Enc. a fornecedor».",
                'encomenda_ver.php?id=' . $eid, ['Produto' => $prod['nome'], 'Quantidade' => $qtd . ' un.', 'Pedido por' => $quem . ($meuArmNome ? " ($meuArmNome)" : ''), 'Encomenda' => '#' . $eid],
                ['assunto' => assunto_encomenda($eid, $nomeForn), 'ref' => 'enc-' . $eid]);
            flash("Pedido lançado: encomenda #$eid em rascunho. O gestor/admin pode alterá-la e enviá-la.");
            redirect('movimentos.php');
        }

        if ($motivo !== '' && !in_array($motivo, MOTIVOS[$tipo], true)) throw new RuntimeException('Motivo inválido.');
        $pdo->beginTransaction();
        $info = registar_movimento($pdo, [
            'produto_id' => $pid, 'tipo' => $tipo,
            'quantidade' => $qtd,
            'armazem_id' => (int)($_POST['armazem_id'] ?? 0), 'zona_id' => (int)($_POST['zona_id'] ?? 0),
            'armazem_destino_id' => (int)($_POST['armazem_destino_id'] ?? 0), 'zona_destino_id' => (int)($_POST['zona_destino_id'] ?? 0),
            'empresa_id' => $tipo === 'transferencia' ? null : ($empId ?: null),
            'motivo' => $motivo, 'observacoes' => $obs,
        ]);
        $pdo->commit();
        auditar('registar', 'movimento', $info['id'], TIPOS_MOV[$tipo] . ': ' . $info['nome'] . ' × ' . (int)$_POST['quantidade']);
        avisar_stock_baixo($pdo, $info);
        [$sitTxt] = situacao($info['depois'], $info['minimo']);
        flash(TIPOS_MOV[$tipo] . " registada: {$info['nome']} — stock total {$info['antes']} → {$info['depois']} un. (mínimo {$info['minimo']}, situação: $sitTxt).");
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash($ex->getMessage(), 'erro');
    }
    redirect('movimentos.php');
}

// ---- dados do formulário ----
$produtos = $pdo->query('SELECT id,referencia,codigo_barras,nome,stock_atual FROM produtos WHERE ativo=1 ORDER BY nome')->fetchAll();
$armazens = $pdo->query('SELECT id,nome FROM armazens WHERE ativo=1 ORDER BY nome')->fetchAll();
$empresasLst = $pdo->query('SELECT id,nome,tipo FROM empresas WHERE ativo=1 ORDER BY nome')->fetchAll();
$stockMap = [];
foreach ($pdo->query('SELECT produto_id, zona_id, quantidade FROM stock_local WHERE quantidade <> 0') as $r) {
    $stockMap[$r['produto_id']][$r['zona_id']] = (int)$r['quantidade'];
}
// ?ref=CAB-001 (vindo da página Produtos) pré-seleciona o produto
$preRef = strtoupper(trim($_GET['ref'] ?? ''));
$preId = null;
foreach ($produtos as $p) { if ($preRef !== '' && strtoupper($p['referencia']) === $preRef) $preId = (int)$p['id']; }
$meuArmazemId = null;
try { $q = $pdo->prepare('SELECT armazem_id FROM utilizadores WHERE id = ?'); $q->execute([user()['id']]); $meuArmazemId = $q->fetchColumn() ?: null; } catch (Throwable $e) { }
$encAbertas = $pdo->query("SELECT e.id, f.nome AS fornecedor, e.empresa_id FROM encomendas e JOIN empresas f ON f.id = e.empresa_id WHERE e.estado = 'enviada' ORDER BY e.id DESC")->fetchAll();
$dadosJs = json_encode(['encomendas' => $encAbertas, 'empresas' => $empresasLst, 'stock' => (object)$stockMap, 'motivos' => MOTIVOS, 'pre' => $preId, 'meuArmazem' => $meuArmazemId,
    'produtos' => array_map(fn($p) => ['id' => $p['id'], 'ref' => strtoupper($p['referencia'])], $produtos)],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);

// ---- filtros do histórico ----
$tipoF = $_GET['tipo'] ?? '';
$q     = trim($_GET['q'] ?? '');
$armF  = (int)($_GET['armazem'] ?? 0);
$de    = $_GET['de'] ?? '';
$ate   = $_GET['ate'] ?? '';
$where = ['1=1']; $par = [];
if (isset(TIPOS_MOV[$tipoF])) { $where[] = 'm.tipo = ?'; $par[] = $tipoF; }
if ($q !== '') {
    $where[] = '(p.nome LIKE ? OR p.referencia LIKE ? OR e.nome LIKE ?)';
    array_push($par, "%$q%", "%$q%", "%$q%");
}
if ($armF) { $where[] = '(m.armazem_id = ? OR m.armazem_destino_id = ?)'; array_push($par, $armF, $armF); }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $de))  { $where[] = 'm.criado_em >= ?'; $par[] = "$de 00:00:00"; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $ate)) { $where[] = 'm.criado_em <= ?'; $par[] = "$ate 23:59:59"; }
$W = implode(' AND ', $where);
$from = 'FROM movimentos m
         JOIN produtos p ON p.id = m.produto_id
         JOIN utilizadores u ON u.id = m.utilizador_id
         LEFT JOIN armazens a ON a.id = m.armazem_id LEFT JOIN zonas z ON z.id = m.zona_id
         LEFT JOIN armazens ad ON ad.id = m.armazem_destino_id LEFT JOIN zonas zd ON zd.id = m.zona_destino_id
         LEFT JOIN empresas e ON e.id = m.empresa_id';
$cnt = $pdo->prepare("SELECT COUNT(*) $from WHERE $W");
$cnt->execute($par);
[$pagina, $paginas, $off] = paginar((int)$cnt->fetchColumn(), 20);
$st = $pdo->prepare("SELECT m.*, p.referencia, p.nome AS produto, u.nome AS utilizador, a.nome AS armazem, z.nome AS zona,
                            ad.nome AS armazem_dest, zd.nome AS zona_dest, e.nome AS empresa
                     $from WHERE $W ORDER BY m.id DESC LIMIT 20 OFFSET " . (int)$off);
$st->execute($par);
$movs = $st->fetchAll();

$titulo = 'Movimentos';
include __DIR__ . '/includes/header.php';
?>
<?php if ($regista): ?>
<form method="post" class="card form" id="form-mov">
  <h3>Registar movimento</h3>
  <?= csrf_field() ?>
  <label>Tipo de movimento
    <select name="tipo" id="tipo">
      <option value="entrada">Entrada</option>
      <option value="saida">Saída</option>
      <option value="transferencia">Transferência</option>
      <option value="entrada_fornecedor">Entrada de fornecedor (encomenda chegou)</option>
      <option value="pedido_fornecedor">Pedido a fornecedor</option>
    </select>
  </label>
  <div id="bloco-produto">
  <label>Referência do produto (escreve e carrega Enter)
    <input type="text" id="scan" list="lista-refs" autocomplete="off" placeholder="Ex.: CAB-001">
  </label>
  <datalist id="lista-refs">
    <?php foreach ($produtos as $p): ?><option value="<?= e($p['referencia']) ?>"><?= e($p['nome']) ?></option><?php endforeach; ?>
  </datalist>
  <div class="row">
    <label>Produto
      <select name="produto_id" id="produto_id" required>
        <option value="">— escolher —</option>
        <?php foreach ($produtos as $p): ?>
          <option value="<?= $p['id'] ?>" data-stock="<?= $p['stock_atual'] ?>"><?= e($p['referencia'] . ' · ' . $p['nome']) ?></option>
        <?php endforeach; ?>
      </select>
      <small class="muted" id="stock-info"></small>
    </label>
    <label>Quantidade<input type="number" name="quantidade" min="1" required></label>
  </div>
  </div>
  <div class="row" id="bloco-local">
    <label><span id="lbl-origem">Armazém</span>
      <select name="armazem_id" id="armazem_id" required>
        <option value="">— escolher —</option>
        <?php foreach ($armazens as $a): ?><option value="<?= $a['id'] ?>"><?= e($a['nome']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Zona
      <select name="zona_id" id="zona_id" required data-zona-de="armazem_id"><option value="">—</option></select>
    </label>
    <label>Motivo
      <select name="motivo" id="motivo"><option value="">— opcional —</option></select>
    </label>
  </div>
  <div class="row" id="bloco-destino" hidden>
    <label>Armazém de destino
      <select name="armazem_destino_id" id="armazem_destino_id">
        <option value="">— escolher —</option>
        <?php foreach ($armazens as $a): ?><option value="<?= $a['id'] ?>"><?= e($a['nome']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Zona de destino
      <select name="zona_destino_id" id="zona_destino_id" data-zona-de="armazem_destino_id"><option value="">—</option></select>
    </label>
  </div>
  <div class="row" id="bloco-empresa">
    <label><span id="empresa-label">Fornecedor</span> (empresa)
      <select name="empresa_id" id="empresa_id"><option value="">— sem empresa —</option></select>
      <small class="muted">Não encontras a empresa? <?= $exporta ? '<a href="empresa_form.php">Regista-a aqui</a>.' : 'Pede ao gestor para a registar.' ?></small>
    </label>
  </div>
  <div class="row" id="bloco-encomenda" hidden>
    <label>Encomenda a fornecedor ainda não entregue
      <select name="encomenda_id" id="encomenda_id"><option value="">— escolher encomenda —</option></select>
      <small class="muted">O gestor/admin recebe a nota e dá a entrada em «Enc. a fornecedor». O stock não é alterado aqui.</small>
    </label>
  </div>
  <label>Observações (opcional)<input name="observacoes" maxlength="255" placeholder="Ex.: nº da encomenda, guia de remessa…"></label>
  <div class="actions"><button class="btn">Registar</button></div>
  <script type="application/json" id="dados-mov"><?= $dadosJs ?></script>
  <?= zonas_json($pdo) ?>
</form>
<?php endif; ?>

<form method="get" class="toolbar wrap">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Produto, referência ou empresa…">
  <select name="tipo"><option value="">Todos os tipos</option>
    <?php foreach (TIPOS_MOV as $k => $v): ?><option value="<?= $k ?>" <?= $tipoF === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
  </select>
  <select name="armazem"><option value="">Todos os armazéns</option>
    <?php foreach ($armazens as $a): ?><option value="<?= $a['id'] ?>" <?= $armF === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['nome']) ?></option><?php endforeach; ?>
  </select>
  <input type="date" name="de" value="<?= e($de) ?>" title="De"><input type="date" name="ate" value="<?= e($ate) ?>" title="Até">
  <button class="btn ghost">Filtrar</button>
  <?php if ($exporta): ?><a class="btn ghost" href="exportar.php?tipo=movimentos&de=<?= e($de) ?>&ate=<?= e($ate) ?>">⬇ CSV</a><?php endif; ?>
</form>

<div class="card table-wrap">
<table>
  <thead><tr><th>Data</th><th>Produto</th><th>Tipo</th><th class="num">Qtd.</th><th>Local</th><th>Empresa</th><th>Motivo</th><th>Utilizador</th><th>Obs.</th></tr></thead>
  <tbody>
  <?php foreach ($movs as $m): ?>
    <tr><td><?= data_pt($m['criado_em']) ?></td>
        <td><?= e($m['referencia']) ?> · <?= e($m['produto']) ?></td>
        <td><span class="tag <?= TAG_MOV[$m['tipo']] ?>"><?= TIPOS_MOV[$m['tipo']] ?></span></td>
        <td class="num"><?= ($m['tipo'] === 'ajuste' && $m['quantidade'] > 0 ? '+' : '') . $m['quantidade'] ?></td>
        <td><?php if ($m['armazem']): ?><?= e($m['armazem']) ?> / <?= e($m['zona']) ?>
            <?php if ($m['tipo'] === 'transferencia'): ?> → <?= e($m['armazem_dest']) ?> / <?= e($m['zona_dest']) ?><?php endif; ?>
            <?php else: ?>—<?php endif; ?></td>
        <td><?= e($m['empresa'] ?? '—') ?></td>
        <td><?= e($m['motivo']) ?></td>
        <td><?= e($m['utilizador']) ?></td>
        <td><?= e($m['observacoes']) ?><?php if ($m['encomenda_id']): ?> <a href="encomenda_ver.php?id=<?= (int)$m['encomenda_id'] ?>">(enc. #<?= (int)$m['encomenda_id'] ?>)</a><?php endif; ?><?php if (!empty($m['encomenda_cliente_id'])): ?> <a href="encomenda_cliente_ver.php?id=<?= (int)$m['encomenda_cliente_id'] ?>">(enc. cliente #<?= (int)$m['encomenda_cliente_id'] ?>)</a><?php endif; ?></td></tr>
  <?php endforeach; if (!$movs): ?><tr><td colspan="9" class="muted">Sem movimentos.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?= render_paginacao($pagina, $paginas) ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
