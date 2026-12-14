<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
$pdo = db();
$gere = pode_gerir_produtos();

$total   = (int)$pdo->query('SELECT COUNT(*) FROM produtos WHERE ativo=1')->fetchColumn();
$unid    = (int)$pdo->query('SELECT COALESCE(SUM(stock_atual),0) FROM produtos WHERE ativo=1')->fetchColumn();
$baixo   = (int)$pdo->query('SELECT COUNT(*) FROM produtos WHERE ativo=1 AND stock_atual <= stock_minimo')->fetchColumn();
$hoje    = (int)$pdo->query('SELECT COUNT(*) FROM movimentos WHERE DATE(criado_em)=CURDATE()')->fetchColumn();
$valorC  = (float)$pdo->query('SELECT COALESCE(SUM(stock_atual*preco_compra),0) FROM produtos WHERE ativo=1')->fetchColumn();
$valorV  = (float)$pdo->query('SELECT COALESCE(SUM(stock_atual*preco_unit),0) FROM produtos WHERE ativo=1')->fetchColumn();
$pedPend = 0;
try { $pedPend = (int)$pdo->query("SELECT COUNT(*) FROM pedidos_compra WHERE estado = 'pendente'")->fetchColumn(); } catch (Throwable $e) {}
$encCliPend = 0;
try { $encCliPend = (int)$pdo->query("SELECT COUNT(*) FROM encomendas_clientes WHERE estado = 'rascunho'")->fetchColumn(); } catch (Throwable $e) {}
$encPend = (int)$pdo->query("SELECT COUNT(*) FROM encomendas WHERE estado = 'enviada'")->fetchColumn();

$alertas = $pdo->query('SELECT referencia,nome,stock_atual,stock_minimo FROM produtos
                        WHERE ativo=1 AND stock_atual <= stock_minimo ORDER BY (stock_atual - stock_minimo) LIMIT 8')->fetchAll();
$ultimos = $pdo->query('SELECT m.tipo,m.quantidade,m.criado_em,p.nome AS produto
                        FROM movimentos m JOIN produtos p ON p.id=m.produto_id ORDER BY m.id DESC LIMIT 8')->fetchAll();
$avisos = $gere ? $pdo->query('SELECT mensagem, email_enviado, criado_em FROM avisos ORDER BY id DESC LIMIT 5')->fetchAll() : [];

// ---- gráfico 1: entradas vs saídas, últimos 14 dias ----
$dias = [];
for ($i = 13; $i >= 0; $i--) $dias[date('Y-m-d', strtotime("-$i day"))] = ['entrada' => 0, 'saida' => 0];
$st = $pdo->query("SELECT DATE(criado_em) d, tipo, SUM(quantidade) q FROM movimentos
                   WHERE tipo IN ('entrada','saida') AND criado_em >= CURDATE() - INTERVAL 13 DAY GROUP BY d, tipo");
foreach ($st as $r) if (isset($dias[$r['d']])) $dias[$r['d']][$r['tipo']] = (int)$r['q'];
$max = 1;
foreach ($dias as $v) $max = max($max, $v['entrada'], $v['saida']);

// ---- gráfico 2: top saídas (30 dias) ----
$top = $pdo->query("SELECT p.nome, SUM(m.quantidade) q FROM movimentos m JOIN produtos p ON p.id = m.produto_id
                    WHERE m.tipo = 'saida' AND m.criado_em >= NOW() - INTERVAL 30 DAY
                    GROUP BY p.id, p.nome ORDER BY q DESC LIMIT 5")->fetchAll();
$topMax = max(1, ...array_map('intval', array_column($top, 'q') ?: [1]));

// ---- gráfico 3: valor do stock por categoria (a custo; se não houver custo, a venda) ----
$cats = $pdo->query("SELECT COALESCE(c.nome,'Sem categoria') AS nome,
                            SUM(p.stock_atual * CASE WHEN p.preco_compra > 0 THEN p.preco_compra ELSE p.preco_unit END) AS v
                     FROM produtos p LEFT JOIN categorias c ON c.id = p.categoria_id
                     WHERE p.ativo = 1 GROUP BY c.id, c.nome HAVING v > 0 ORDER BY v DESC")->fetchAll();
$catMax = max(1, ...array_map('floatval', array_column($cats, 'v') ?: [1]));

$msgAlerta = null; $msgTotal = 0;
try {
    $q = $pdo->prepare('SELECT COUNT(*) FROM mensagens WHERE para_id = ? AND lida = 0'); $q->execute([user()['id']]); $msgTotal = (int)$q->fetchColumn();
    if ($msgTotal) {
        $q = $pdo->prepare('SELECT m.de_id, u.nome, m.texto FROM mensagens m JOIN utilizadores u ON u.id = m.de_id WHERE m.para_id = ? AND m.lida = 0 ORDER BY m.id DESC LIMIT 1');
        $q->execute([user()['id']]); $msgAlerta = $q->fetch();
    }
} catch (Throwable $e) { }
$titulo = 'Olá, ' . explode(' ', user()['nome'])[0];
include __DIR__ . '/includes/header.php';
?>
<?php if ($msgAlerta): ?>
<a class="alerta-msg" href="contactos.php?com=<?= (int)$msgAlerta['de_id'] ?>">
  <strong>💬 <?= $msgTotal ?> mensagem<?= $msgTotal === 1 ? '' : 's' ?> por ler</strong>
  <span>Última de <?= e($msgAlerta['nome']) ?>: «<?= e(mb_strimwidth($msgAlerta['texto'], 0, 90, '…')) ?>»</span>
  <em>Abrir conversa →</em>
</a>
<?php endif; ?>
<div class="cards">
  <div class="card stat"><span>Produtos ativos</span><strong><?= $total ?></strong></div>
  <div class="card stat"><span>Unidades em stock</span><strong><?= $unid ?></strong></div>
  <div class="card stat <?= $baixo ? 'warn' : '' ?>"><span>Abaixo do mínimo</span><strong><?= $baixo ?></strong></div>
  <div class="card stat"><span>Movimentos hoje</span><strong><?= $hoje ?></strong></div>
  <div class="card stat"><span>Enc. a fornecedor por receber</span><strong><?= $encPend ?></strong></div>
  <div class="card stat"><span>Enc. de clientes por expedir</span><strong><?= $encCliPend ?></strong></div>
  <?php if ($gere): ?>
    <div class="card stat"><span>Stock a custo</span><strong><?= eur($valorC) ?></strong></div>
    <div class="card stat"><span>Stock a preço de venda</span><strong><?= eur($valorV) ?></strong></div>
  <?php endif; ?>
</div>

<section class="card">
  <h3>Entradas e saídas · últimos 14 dias</h3>
  <?php
    $W = 640; $H = 220; $pad = 28; $baseY = $H - 26; $areaH = $baseY - 16;
    $n = count($dias); $slot = ($W - 2 * $pad) / $n; $bw = $slot * 0.34; $i = 0;
  ?>
  <div class="chart-wrap">
  <svg viewBox="0 0 <?= $W ?> <?= $H ?>" class="chart" role="img" aria-label="Entradas e saídas por dia">
    <line x1="<?= $pad ?>" y1="<?= $baseY ?>" x2="<?= $W - $pad ?>" y2="<?= $baseY ?>" stroke="#ddd"/>
    <?php foreach ($dias as $d => $v):
        $x = $pad + $i * $slot + $slot * 0.12;
        $he = $areaH * $v['entrada'] / $max; $hs = $areaH * $v['saida'] / $max; ?>
      <rect x="<?= round($x, 1) ?>" y="<?= round($baseY - $he, 1) ?>" width="<?= round($bw, 1) ?>" height="<?= round($he, 1) ?>" rx="3" fill="#2f9e77"><title><?= date('d/m', strtotime($d)) ?> · entradas: <?= $v['entrada'] ?></title></rect>
      <rect x="<?= round($x + $bw + 2, 1) ?>" y="<?= round($baseY - $hs, 1) ?>" width="<?= round($bw, 1) ?>" height="<?= round($hs, 1) ?>" rx="3" fill="#ff7005"><title><?= date('d/m', strtotime($d)) ?> · saídas: <?= $v['saida'] ?></title></rect>
      <?php if ($i % 2 === 0): ?><text x="<?= round($x + $bw, 1) ?>" y="<?= $H - 8 ?>" font-size="10" text-anchor="middle" fill="#7a8194"><?= date('d/m', strtotime($d)) ?></text><?php endif; ?>
    <?php $i++; endforeach; ?>
  </svg>
  </div>
  <p class="legenda"><span class="dot" style="background:#2f9e77"></span> Entradas &nbsp; <span class="dot" style="background:#ff7005"></span> Saídas &nbsp; <small class="muted">(unidades por dia)</small></p>
</section>

<div class="grid2">
  <section class="card">
    <h3>Mais saídas · últimos 30 dias</h3>
    <?php if (!$top): ?><p class="muted">Ainda não há saídas.</p><?php endif; ?>
    <?php foreach ($top as $t): ?>
      <div class="hbar"><span class="lbl"><?= e($t['nome']) ?></span>
        <span class="bar"><span style="width:<?= round(100 * $t['q'] / $topMax) ?>%"></span></span><b><?= (int)$t['q'] ?></b></div>
    <?php endforeach; ?>
  </section>
  <section class="card">
    <h3>Valor do stock por categoria</h3>
    <?php if (!$cats): ?><p class="muted">Sem dados.</p><?php endif; ?>
    <?php foreach ($cats as $c): ?>
      <div class="hbar"><span class="lbl"><?= e($c['nome']) ?></span>
        <span class="bar"><span class="v" style="width:<?= round(100 * $c['v'] / $catMax) ?>%"></span></span><b><?= eur($c['v']) ?></b></div>
    <?php endforeach; ?>
  </section>
</div>

<div class="grid2">
  <section class="card">
    <h3>Alertas de stock baixo</h3>
    <?php if (!$alertas): ?><p class="muted">Tudo em ordem. 🎉</p><?php else: ?>
    <table><thead><tr><th>Ref.</th><th>Produto</th><th class="num">Stock</th><th class="num">Mín.</th></tr></thead><tbody>
    <?php foreach ($alertas as $a): ?>
      <tr><td><?= e($a['referencia']) ?></td><td><?= e($a['nome']) ?></td>
          <td class="num"><span class="tag bad"><?= $a['stock_atual'] ?></span></td><td class="num"><?= $a['stock_minimo'] ?></td></tr>
    <?php endforeach; ?></tbody></table>
    <?php if ($gere): ?><p><a href="encomendas.php">Ver reposição sugerida →</a></p><?php endif; ?>
    <?php endif; ?>
  </section>
  <section class="card">
    <h3>Últimos movimentos</h3>
    <?php if (!$ultimos): ?><p class="muted">Ainda não há movimentos.</p><?php else: ?>
    <table><thead><tr><th>Quando</th><th>Produto</th><th>Tipo</th><th class="num">Qtd.</th></tr></thead><tbody>
    <?php foreach ($ultimos as $m): ?>
      <tr><td><?= data_pt($m['criado_em']) ?></td><td><?= e($m['produto']) ?></td>
          <td><span class="tag <?= TAG_MOV[$m['tipo']] ?>"><?= TIPOS_MOV[$m['tipo']] ?></span></td>
          <td class="num"><?= $m['quantidade'] ?></td></tr>
    <?php endforeach; ?></tbody></table><?php endif; ?>
  </section>
</div>

<?php if ($gere && $avisos): ?>
<section class="card">
  <h3>Avisos recentes de stock</h3>
  <?php foreach ($avisos as $a): ?>
    <p><span class="tag warn">Aviso</span> <?= e($a['mensagem']) ?> <small class="muted"><?= data_pt($a['criado_em']) ?><?= $a['email_enviado'] ? ' · email enviado' : '' ?></small></p>
  <?php endforeach; ?>
</section>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
