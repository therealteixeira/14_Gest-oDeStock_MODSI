<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT referencia, codigo_barras, nome, preco_unit FROM produtos WHERE id = ?');
$st->execute([$id]);
$p = $st->fetch() ?: redirect('produtos.php');
$codigo = $p['codigo_barras'] ?: $p['referencia'];
?>
<!DOCTYPE html>
<html lang="pt"><head><meta charset="UTF-8"><title>Etiqueta · <?= e($p['referencia']) ?></title>
<style>
  body{font-family:Arial,sans-serif;margin:30px;text-align:center}
  .et{display:inline-block;border:1px dashed #999;padding:18px 26px;border-radius:8px}
  .et h2{margin:0 0 4px;font-size:18px} .et p{margin:2px 0;color:#444}
  .cod{font-family:monospace;letter-spacing:2px;margin-top:6px}
  button{margin-top:22px;padding:10px 22px;font-size:15px;cursor:pointer}
  @media print{button{display:none} .et{border:0}}
</style></head>
<body>
  <div class="et">
    <p style="font-size:11px;letter-spacing:2px;text-transform:uppercase;color:#666"><?= e(EMPRESA_NOME) ?></p>
    <h2><?= e($p['nome']) ?></h2>
    <p>Ref. <?= e($p['referencia']) ?> · <?= eur($p['preco_unit']) ?></p>
    <?= code39_svg($codigo, 70) ?>
    <div class="cod"><?= e(strtoupper($codigo)) ?></div>
  </div><br>
  <button onclick="window.print()">Imprimir</button>
</body></html>
