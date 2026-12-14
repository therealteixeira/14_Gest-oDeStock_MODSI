<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_role(['gestor', 'admin']);
$pdo = db();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$p = ['referencia'=>'','codigo_barras'=>'','nome'=>'','descricao'=>'','categoria_id'=>'','fornecedor_id'=>'',
      'preco_compra'=>'0.00','preco_unit'=>'0.00','stock_atual'=>0,'stock_minimo'=>0,'imagem'=>null,'ficha_tecnica'=>null];
if ($id) {
    $st = $pdo->prepare('SELECT * FROM produtos WHERE id = ?');
    $st->execute([$id]);
    $p = $st->fetch() ?: redirect('produtos.php');
}
$cats  = $pdo->query('SELECT * FROM categorias ORDER BY nome')->fetchAll();
$forns = $pdo->query("SELECT id, nome FROM empresas WHERE ativo = 1 AND tipo IN ('fornecedor','ambos') ORDER BY nome")->fetchAll();
$armazens = $pdo->query('SELECT id, nome FROM armazens WHERE ativo = 1 ORDER BY nome')->fetchAll();
$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ref    = strtoupper(trim($_POST['referencia'] ?? ''));
    $barras = trim($_POST['codigo_barras'] ?? '') ?: null;
    $nome   = trim($_POST['nome'] ?? '');
    $desc   = trim($_POST['descricao'] ?? '');
    $pcomp  = (float)str_replace(',', '.', $_POST['preco_compra'] ?? '0');
    $pvend  = (float)str_replace(',', '.', $_POST['preco_unit'] ?? '0');
    $min    = (int)($_POST['stock_minimo'] ?? 0);
    $ini    = (int)($_POST['stock_atual'] ?? 0);
    $cat    = (int)($_POST['categoria_id'] ?? 0) ?: null;
    $nova   = trim($_POST['nova_categoria'] ?? '');
    $forn   = (int)($_POST['fornecedor_id'] ?? 0) ?: null;
    $aid    = (int)($_POST['armazem_id'] ?? 0);
    $zid    = (int)($_POST['zona_id'] ?? 0);

    $p = array_merge($p, ['referencia'=>$ref,'codigo_barras'=>$barras,'nome'=>$nome,'descricao'=>$desc,'categoria_id'=>$cat,
        'fornecedor_id'=>$forn,'preco_compra'=>$pcomp,'preco_unit'=>$pvend,'stock_minimo'=>$min,'stock_atual'=>$ini]);

    if (($id && $ref === '') || $nome === '') $erro = 'Referência e nome são obrigatórios.';
    elseif ($pcomp < 0 || $pvend < 0 || $min < 0 || $ini < 0) $erro = 'Valores não podem ser negativos.';
    elseif (!$id && $ini > 0 && (!$aid || !$zid)) $erro = 'Para dar stock inicial, escolhe o armazém e a zona onde ele fica.';
    else {
        $novaImg = $novaFicha = null;
        try {
            $novaImg   = guardar_upload('imagem', 'produtos', ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'], 2 * 1048576);
            $novaFicha = guardar_upload('ficha', 'fichas', ['application/pdf' => 'pdf'], 5 * 1048576);

            $pdo->beginTransaction();
            if ($nova !== '') {
                $pdo->prepare('INSERT IGNORE INTO categorias (nome) VALUES (?)')->execute([$nova]);
                $s = $pdo->prepare('SELECT id FROM categorias WHERE nome = ?');
                $s->execute([$nova]);
                $cat = (int)$s->fetchColumn();
            }
            if (!$id && $ref === '') $ref = proxima_referencia($pdo, $forn);
            if ($id) {
                $pdo->prepare('UPDATE produtos SET referencia=?,codigo_barras=?,nome=?,descricao=?,categoria_id=?,fornecedor_id=?,
                               preco_compra=?,preco_unit=?,stock_minimo=?,imagem=COALESCE(?,imagem),ficha_tecnica=COALESCE(?,ficha_tecnica) WHERE id=?')
                    ->execute([$ref, $barras, $nome, $desc, $cat, $forn, $pcomp, $pvend, $min, $novaImg, $novaFicha, $id]);
                $destino = $id;
            } else {
                $pdo->prepare('INSERT INTO produtos (referencia,codigo_barras,nome,descricao,categoria_id,fornecedor_id,preco_compra,preco_unit,stock_atual,stock_minimo,imagem,ficha_tecnica)
                               VALUES (?,?,?,?,?,?,?,?,0,?,?,?)')
                    ->execute([$ref, $barras, $nome, $desc, $cat, $forn, $pcomp, $pvend, $min, $novaImg, $novaFicha]);
                $destino = (int)$pdo->lastInsertId();
                if ($ini > 0) {
                    registar_movimento($pdo, ['produto_id' => $destino, 'tipo' => 'entrada', 'quantidade' => $ini,
                        'armazem_id' => $aid, 'zona_id' => $zid, 'empresa_id' => $forn, 'motivo' => 'Stock inicial',
                        'observacoes' => 'Stock inicial']);
                }
            }
            $pdo->commit();
            if ($id) {
                if ($novaImg) apagar_upload('produtos', $p['imagem'] ?? null);
                if ($novaFicha) apagar_upload('fichas', $p['ficha_tecnica'] ?? null);
            }
            auditar($id ? 'editar' : 'criar', 'produto', $destino, "$ref · $nome");
            flash('Produto guardado.');
            redirect('produtos.php');
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            apagar_upload('produtos', $novaImg); apagar_upload('fichas', $novaFicha);
            $erro = $ex->getMessage();
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            apagar_upload('produtos', $novaImg); apagar_upload('fichas', $novaFicha);
            $erro = $ex->getCode() === '23000' ? 'Já existe um produto com essa referência ou código de barras.' : 'Erro ao guardar o produto.';
        }
    }
}

$titulo = $id ? 'Editar produto' : 'Novo produto';
include __DIR__ . '/includes/header.php';
?>
<?php if ($erro): ?><div class="flash erro"><?= e($erro) ?></div><?php endif; ?>
<form method="post" class="card form" enctype="multipart/form-data">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <div class="row">
    <label>Referência<input name="referencia" maxlength="40" placeholder="Vazio = gerar (ex.: EFA-001, pelo fornecedor)" value="<?= e($p['referencia']) ?>"></label>
    <label>Código de barras (opcional)<input name="codigo_barras" maxlength="40" value="<?= e($p['codigo_barras']) ?>"><small class="muted">Se vazio, a etiqueta usa a referência.</small></label>
    <label>Nome<input name="nome" required maxlength="120" value="<?= e($p['nome']) ?>"></label>
  </div>
  <label>Descrição<input name="descricao" maxlength="255" value="<?= e($p['descricao']) ?>"></label>
  <div class="row">
    <label>Categoria
      <select name="categoria_id"><option value="">— sem categoria —</option>
        <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= (int)$p['categoria_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nome']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>…ou nova categoria<input name="nova_categoria" maxlength="80"></label>
    <label>Fornecedor habitual
      <select name="fornecedor_id"><option value="">— sem fornecedor —</option>
        <?php foreach ($forns as $fo): ?><option value="<?= $fo['id'] ?>" <?= (int)$p['fornecedor_id'] === (int)$fo['id'] ? 'selected' : '' ?>><?= e($fo['nome']) ?></option><?php endforeach; ?>
      </select>
    </label>
  </div>
  <div class="row">
    <label>Preço de compra (€)<input name="preco_compra" id="preco_compra" inputmode="decimal" value="<?= e($p['preco_compra']) ?>"></label>
    <label>Preço de venda (€)<input name="preco_unit" id="preco_unit" inputmode="decimal" value="<?= e($p['preco_unit']) ?>"></label>
    <label>Margem<input id="margem" disabled value="—"></label>
    <label>Stock mínimo<input type="number" min="0" name="stock_minimo" value="<?= (int)$p['stock_minimo'] ?>"></label>
  </div>
  <?php if (!$id): ?>
  <div class="row">
    <label>Stock inicial<input type="number" min="0" name="stock_atual" value="<?= (int)$p['stock_atual'] ?>"></label>
    <label>Armazém do stock inicial
      <select name="armazem_id" id="armazem_id"><option value="">—</option>
        <?php foreach ($armazens as $a): ?><option value="<?= $a['id'] ?>"><?= e($a['nome']) ?></option><?php endforeach; ?>
      </select></label>
    <label>Zona<select name="zona_id" id="zona_id" data-zona-de="armazem_id"><option value="">—</option></select></label>
  </div>
  <?= zonas_json($pdo) ?>
  <?php else: ?>
    <p class="muted">Stock atual: <strong><?= (int)$p['stock_atual'] ?></strong> un. (altera-se por movimentos, transferências ou contagens).</p>
  <?php endif; ?>
  <div class="row">
    <label>Fotografia (JPG, PNG ou WebP, máx. 2 MB)<input type="file" name="imagem" accept="image/jpeg,image/png,image/webp">
      <?php if ($p['imagem']): ?><img class="thumb big" src="<?= BASE_URL ?>/uploads/produtos/<?= e($p['imagem']) ?>" alt=""><?php endif; ?></label>
    <label>Ficha técnica (PDF, máx. 5 MB)<input type="file" name="ficha" accept="application/pdf">
      <?php if ($p['ficha_tecnica']): ?><small><a href="<?= BASE_URL ?>/uploads/fichas/<?= e($p['ficha_tecnica']) ?>" target="_blank">📄 Ver ficha atual</a></small><?php endif; ?></label>
  </div>
  <div class="actions"><button class="btn">Guardar</button><a href="produtos.php">Cancelar</a></div>
</form>
<?php include __DIR__ . '/includes/footer.php'; ?>
