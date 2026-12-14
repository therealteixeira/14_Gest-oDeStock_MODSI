<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
$pdo = db();
$gere = pode_gerir_produtos();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    require_role(['gestor', 'admin']);
    $pid = (int)($_POST['id'] ?? 0);
    $pdo->prepare('UPDATE produtos SET ativo = 1 - ativo WHERE id = ?')->execute([$pid]);
    auditar('alternar_estado', 'produto', $pid);
    flash('Estado do produto atualizado.');
    redirect('produtos.php');
}

// ---- filtros ----
$q    = trim($_GET['q'] ?? '');
$cat  = (int)($_GET['categoria'] ?? 0);
$forn = (int)($_GET['fornecedor'] ?? 0);
$sit  = $_GET['situacao'] ?? '';
$est  = $_GET['estado'] ?? 'ativos';

$where = ['1=1']; $par = [];
if ($q !== '') {
    $where[] = '(p.nome LIKE ? OR p.referencia LIKE ? OR p.codigo_barras LIKE ?)';
    array_push($par, "%$q%", "%$q%", "%$q%");
}
if ($cat)  { $where[] = 'p.categoria_id = ?';  $par[] = $cat; }
if ($forn) { $where[] = 'p.fornecedor_id = ?'; $par[] = $forn; }
if ($sit === 'esgotado') $where[] = 'p.stock_atual <= 0';
elseif ($sit === 'baixo') $where[] = 'p.stock_atual > 0 AND p.stock_atual <= p.stock_minimo';
elseif ($sit === 'ok') $where[] = 'p.stock_atual > p.stock_minimo';
if ($est === 'ativos') $where[] = 'p.ativo = 1';
elseif ($est === 'inativos') $where[] = 'p.ativo = 0';
$W = implode(' AND ', $where);

$cnt = $pdo->prepare("SELECT COUNT(*) FROM produtos p WHERE $W");
$cnt->execute($par);
[$pagina, $paginas, $off] = paginar((int)$cnt->fetchColumn(), 15);

$st = $pdo->prepare("SELECT p.*, c.nome AS categoria, f.nome AS fornecedor
                     FROM produtos p
                     LEFT JOIN categorias c ON c.id = p.categoria_id
                     LEFT JOIN empresas f ON f.id = p.fornecedor_id
                     WHERE $W ORDER BY p.ativo DESC, p.nome LIMIT 15 OFFSET " . (int)$off);
$st->execute($par);
$produtos = $st->fetchAll();

$cats  = $pdo->query('SELECT id, nome FROM categorias ORDER BY nome')->fetchAll();
$forns = $pdo->query("SELECT id, nome FROM empresas WHERE tipo IN ('fornecedor','ambos') ORDER BY nome")->fetchAll();

$titulo = 'Inventário';
include __DIR__ . '/includes/header.php';
?>
<form method="get" class="toolbar wrap">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Referência, nome ou código de barras…">
  <select name="categoria"><option value="">Todas as categorias</option>
    <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $cat === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nome']) ?></option><?php endforeach; ?>
  </select>
  <select name="fornecedor"><option value="">Todos os fornecedores</option>
    <?php foreach ($forns as $f): ?><option value="<?= $f['id'] ?>" <?= $forn === (int)$f['id'] ? 'selected' : '' ?>><?= e($f['nome']) ?></option><?php endforeach; ?>
  </select>
  <select name="situacao">
    <option value="">Qualquer situação</option>
    <option value="ok" <?= $sit === 'ok' ? 'selected' : '' ?>>OK</option>
    <option value="baixo" <?= $sit === 'baixo' ? 'selected' : '' ?>>Stock baixo</option>
    <option value="esgotado" <?= $sit === 'esgotado' ? 'selected' : '' ?>>Esgotado</option>
  </select>
  <select name="estado">
    <option value="ativos" <?= $est === 'ativos' ? 'selected' : '' ?>>Só ativos</option>
    <option value="inativos" <?= $est === 'inativos' ? 'selected' : '' ?>>Só desativados</option>
    <option value="todos" <?= $est === 'todos' ? 'selected' : '' ?>>Todos</option>
  </select>
  <button class="btn ghost">Filtrar</button>
  <?php if ($gere): ?>
    <a class="btn ghost" href="exportar.php?tipo=inventario">⬇ CSV</a>
    <a class="btn" href="produto_form.php">+ Novo produto</a>
  <?php endif; ?>
</form>

<div class="card table-wrap">
<table>
  <thead><tr><th></th><th>Ref.</th><th>Produto</th><th>Categoria</th><th>Fornecedor</th>
    <th class="num">Venda</th><?php if ($gere): ?><th class="num">Margem</th><?php endif; ?>
    <th class="num">Stock</th><th class="num">Mín.</th><th>Situação</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($produtos as $p):
      [$sitTxt, $sitCls] = situacao((int)$p['stock_atual'], (int)$p['stock_minimo']);
      $margem = $p['preco_unit'] > 0 ? (($p['preco_unit'] - $p['preco_compra']) / $p['preco_unit']) * 100 : null; ?>
    <tr class="<?= $p['ativo'] ? '' : 'inativo' ?>">
      <td><?php if ($p['imagem']): ?><img class="thumb" src="<?= BASE_URL ?>/uploads/produtos/<?= e($p['imagem']) ?>" alt=""><?php endif; ?></td>
      <td><?= e($p['referencia']) ?></td>
      <td><strong><?= e($p['nome']) ?></strong><br><small class="muted"><?= e($p['descricao']) ?></small>
        <?php if ($p['ficha_tecnica']): ?><br><small><a href="<?= BASE_URL ?>/uploads/fichas/<?= e($p['ficha_tecnica']) ?>" target="_blank">📄 Ficha técnica</a></small><?php endif; ?></td>
      <td><?= e($p['categoria'] ?? '—') ?></td>
      <td><?= e($p['fornecedor'] ?? '—') ?></td>
      <td class="num"><?= eur($p['preco_unit']) ?></td>
      <?php if ($gere): ?><td class="num"><?= $margem === null ? '—' : number_format($margem, 0) . ' %' ?></td><?php endif; ?>
      <td class="num"><strong><?= $p['stock_atual'] ?></strong></td>
      <td class="num"><?= $p['stock_minimo'] ?></td>
      <td><span class="tag <?= $sitCls ?>"><?= $sitTxt ?></span></td>
      <td class="acoes">
        <a href="produto_stock.php?id=<?= $p['id'] ?>">Locais</a>
        <a href="etiqueta.php?id=<?= $p['id'] ?>" target="_blank">Etiqueta</a>
        <?php if ($gere): ?>
          <a href="produto_form.php?id=<?= $p['id'] ?>">Editar</a>
          <form method="post" data-confirm="<?= $p['ativo'] ? 'Desativar este produto?' : 'Reativar este produto?' ?>">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= $p['id'] ?>">
            <button class="link"><?= $p['ativo'] ? 'Desativar' : 'Reativar' ?></button>
          </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; if (!$produtos): ?><tr><td colspan="11" class="muted">Nenhum produto encontrado.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?= render_paginacao($pagina, $paginas) ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
