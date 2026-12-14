<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_role(['gestor', 'admin']);
$pdo = db();
$MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
$resultado = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $f = $_FILES['fotos'] ?? null;
    $n = $f ? count($f['name']) : 0;
    $dir = __DIR__ . '/uploads/produtos';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $fi = new finfo(FILEINFO_MIME_TYPE);
    for ($i = 0; $i < $n; $i++) {
        $nome = $f['name'][$i];
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $stem = pathinfo($nome, PATHINFO_FILENAME);
        if ($f['error'][$i] !== UPLOAD_ERR_OK) { $resultado[] = [$nome, false, 'Falha no envio.']; continue; }
        if ($f['size'][$i] > 3 * 1048576) { $resultado[] = [$nome, false, 'Ficheiro acima de 3 MB.']; continue; }
        $mime = $fi->file($f['tmp_name'][$i]);
        if (!isset($MIMES[$mime])) { $resultado[] = [$nome, false, 'Só JPG, PNG ou WEBP.']; continue; }
        // o nome do ficheiro tem de ser a referência (12.04.003.jpg) ou o nome exato do produto
        $st = $pdo->prepare('SELECT id, imagem, referencia FROM produtos WHERE referencia = ? OR nome = ? LIMIT 1');
        $st->execute([$stem, $stem]);
        $p = $st->fetch();
        if (!$p) { $resultado[] = [$nome, false, 'Nenhum produto com esta referência/nome.']; continue; }
        $novo = bin2hex(random_bytes(10)) . '.' . $MIMES[$mime];
        if (!move_uploaded_file($f['tmp_name'][$i], "$dir/$novo")) { $resultado[] = [$nome, false, 'Sem permissões na pasta uploads.']; continue; }
        $pdo->prepare('UPDATE produtos SET imagem = ? WHERE id = ?')->execute([$novo, $p['id']]);
        apagar_upload('produtos', $p['imagem']);   // só apaga ficheiros enviados (as ilustrações ilus-* ficam)
        auditar('editar', 'produto', (int)$p['id'], 'foto importada');
        $resultado[] = [$nome, true, 'Associada a ' . $p['referencia']];
    }
}
$sem = $pdo->query("SELECT referencia, nome FROM produtos WHERE ativo = 1 AND (imagem IS NULL OR imagem LIKE 'ilus-%') ORDER BY referencia")->fetchAll();

$titulo = 'Importar fotos de produtos';
include __DIR__ . '/includes/header.php';
?>
<form method="post" enctype="multipart/form-data" class="card form">
  <?= csrf_field() ?>
  <p>Escolhe várias fotos de uma vez. <strong>O nome de cada ficheiro tem de ser a referência do produto</strong>
     (ex.: <code>12.02.001.jpg</code>) ou o nome exato do produto. JPG, PNG ou WEBP, até 3 MB cada.</p>
  <label>Fotos<input type="file" name="fotos[]" multiple accept="image/jpeg,image/png,image/webp" required></label>
  <div class="actions"><button class="btn">Importar</button><a href="catalogo.php">← Produtos</a></div>
</form>
<?php if ($resultado): ?>
<div class="card table-wrap"><table>
  <thead><tr><th>Ficheiro</th><th>Resultado</th></tr></thead><tbody>
  <?php foreach ($resultado as [$nome, $ok, $msg]): ?>
    <tr><td><?= e($nome) ?></td><td><span class="tag <?= $ok ? 'ok' : 'bad' ?>"><?= $ok ? 'OK' : 'Erro' ?></span> <?= e($msg) ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
<?php endif; ?>
<section class="card table-wrap">
  <h3>Produtos ainda sem foto real (<?= count($sem) ?>)</h3>
  <table><thead><tr><th>Referência</th><th>Produto</th></tr></thead><tbody>
  <?php foreach ($sem as $s): ?><tr><td><?= e($s['referencia']) ?></td><td><?= e($s['nome']) ?></td></tr><?php endforeach; ?>
  </tbody></table>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
