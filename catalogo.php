<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
$pdo = db();
$gere = pode_gerir_produtos();
$q = trim($_GET['q'] ?? '');

$produtos = $pdo->query('SELECT p.*, c.nome AS categoria, f.nome AS fornecedor
                         FROM produtos p
                         LEFT JOIN categorias c ON c.id = p.categoria_id
                         LEFT JOIN empresas f ON f.id = p.fornecedor_id
                         WHERE p.ativo = 1 ORDER BY p.nome LIMIT 500')->fetchAll();

$locais = [];
foreach ($pdo->query('SELECT s.produto_id, a.nome AS armazem, z.nome AS zona, s.quantidade
                      FROM stock_local s JOIN armazens a ON a.id = s.armazem_id JOIN zonas z ON z.id = s.zona_id
                      WHERE s.quantidade > 0 ORDER BY a.nome, z.nome') as $l) {
    $locais[$l['produto_id']][] = $l;
}


$tokens = array_filter(preg_split('/\s+/', mb_strtolower($q)));
$busca = fn($p) => mb_strtolower($p['referencia'] . ' ' . $p['nome'] . ' ' . $p['descricao'] . ' ' . $p['categoria'] . ' ' . $p['fornecedor']);
if ($tokens) {
    $produtos = array_values(array_filter($produtos, function ($p) use ($tokens, $busca) {
        $b = $busca($p);
        foreach ($tokens as $t) if (mb_strpos($b, $t) === false) return false;
        return true;
    }));
}

$titulo = 'Produtos';
include __DIR__ . '/includes/header.php';
?>
<form method="get" class="toolbar" onsubmit="return false">
  <input type="search" id="pesq" name="q" value="<?= e($q) ?>" autofocus autocomplete="off"
         placeholder="Pesquisar por nome ou referência (ex.: disjuntor, CAB-001)…">
  <span class="muted" id="contagem"><?= count($produtos) ?> produtos</span>
  <?php if ($gere): ?><a class="btn ghost" href="fotos_importar.php">📷 Importar fotos</a><?php endif; ?>
</form>

<div class="pgrid" id="pgrid">
<?php foreach ($produtos as $p):
    [$sitTxt, $sitCls] = situacao((int)$p['stock_atual'], (int)$p['stock_minimo']); ?>
  <article class="pcard" data-busca="<?= e($busca($p)) ?>">
    <div class="pfoto">
      <?php if ($p['imagem']): ?><img src="<?= BASE_URL ?>/uploads/produtos/<?= e($p['imagem']) ?>" alt="">
      <?php else: ?><span>▦</span><?php endif; ?>
    </div>
    <div class="pinfo">
      <small class="pref"><?= e($p['referencia']) ?></small>
      <h3><?= e($p['nome']) ?></h3>
      <?php if ($p['descricao']): ?><p class="muted"><?= e($p['descricao']) ?></p><?php endif; ?>
      <p class="pmeta"><?= e($p['categoria'] ?? 'Sem categoria') ?><?= $p['fornecedor'] ? ' · ' . e($p['fornecedor']) : '' ?></p>
      <p class="pstock"><strong><?= (int)$p['stock_atual'] ?></strong> un. em stock
        <span class="tag <?= $sitCls ?>"><?= $sitTxt ?></span></p>
      <?php if (!empty($locais[$p['id']])): ?>
        <div class="chips">
        <?php foreach ($locais[$p['id']] as $l): ?>
          <span class="chip"><?= e($l['armazem']) ?> / <?= e($l['zona']) ?>: <?= (int)$l['quantidade'] ?></span>
        <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <p class="pprice">Venda: <strong><?= eur($p['preco_unit']) ?></strong></p>
      <p class="pacoes">
        <a href="movimentos.php?ref=<?= urlencode($p['referencia']) ?>">Registar movimento</a>
        <a href="produto_stock.php?id=<?= $p['id'] ?>">Locais</a>
        <?php if ($p['ficha_tecnica']): ?><a href="<?= BASE_URL ?>/uploads/fichas/<?= e($p['ficha_tecnica']) ?>" target="_blank">Ficha técnica</a><?php endif; ?>
        <?php if ($gere): ?><a href="produto_form.php?id=<?= $p['id'] ?>">Editar</a><?php endif; ?>
      </p>
    </div>
  </article>
<?php endforeach; ?>
</div>
<p class="muted" id="vazio" <?= $produtos ? 'hidden' : '' ?>>Nenhum produto corresponde à pesquisa.</p>

<script>
(function () {
  const campo = document.getElementById('pesq');
  const cartoes = [...document.querySelectorAll('#pgrid .pcard')];
  const total = document.getElementById('contagem');
  const vazio = document.getElementById('vazio');
  function filtrar() {
    const palavras = campo.value.toLowerCase().split(/\s+/).filter(Boolean);
    let n = 0;
    cartoes.forEach(c => {
      const ok = palavras.every(p => c.dataset.busca.includes(p));
      c.hidden = !ok;
      if (ok) n++;
    });
    total.textContent = n + (n === 1 ? ' produto' : ' produtos');
    vazio.hidden = n > 0;
  }
  campo.addEventListener('input', filtrar);
  filtrar();
  campo.setSelectionRange(campo.value.length, campo.value.length);
})();
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
