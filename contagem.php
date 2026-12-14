<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_role(['gestor', 'admin']);
$pdo = db();

$aid = (int)($_GET['armazem'] ?? $_POST['armazem_id'] ?? 0);
$zid = (int)($_GET['zona'] ?? $_POST['zona_id'] ?? 0);
$armazens = $pdo->query('SELECT id, nome FROM armazens WHERE ativo = 1 ORDER BY nome')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $motivo = trim($_POST['motivo'] ?? '');
    $nota = trim($_POST['nota'] ?? '');
    try {
        if (!in_array($motivo, MOTIVOS_AJUSTE, true)) throw new RuntimeException('Escolhe o motivo do ajuste (obrigatório).');
        $pdo->beginTransaction();
        validar_local($pdo, $aid, $zid);
        $n = 0; $mais = 0; $menos = 0; $avisos = [];
        foreach (($_POST['contagem'] ?? []) as $pid => $valor) {
            if ($valor === '' || !ctype_digit((string)$valor)) continue;
            $pid = (int)$pid;
            $diff = (int)$valor - stock_zona($pdo, $pid, $zid);
            if ($diff === 0) continue;
            $info = registar_movimento($pdo, ['produto_id' => $pid, 'tipo' => 'ajuste', 'quantidade' => $diff,
                'armazem_id' => $aid, 'zona_id' => $zid, 'motivo' => $motivo, 'observacoes' => $nota ?: 'Contagem de inventário']);
            $avisos[] = $info;
            $n++; if ($diff > 0) $mais += $diff; else $menos += -$diff;
        }
        $pdo->commit();
        foreach ($avisos as $i) avisar_stock_baixo($pdo, $i);
        auditar('contagem', 'armazem', $aid, "zona #$zid: $n ajustes (+$mais / -$menos) — $motivo");
        flash($n ? "Contagem aplicada: $n ajustes (+$mais / −$menos unidades)." : 'Contagem guardada: não havia diferenças.');
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash($ex->getMessage(), 'erro');
    }
    redirect("contagem.php?armazem=$aid&zona=$zid");
}

$produtos = [];
if ($aid && $zid) {
    $st = $pdo->prepare('SELECT p.id, p.referencia, p.nome, COALESCE(s.quantidade, 0) AS sistema
                         FROM produtos p LEFT JOIN stock_local s ON s.produto_id = p.id AND s.zona_id = ?
                         WHERE p.ativo = 1 ORDER BY p.nome');
    $st->execute([$zid]);
    $produtos = $st->fetchAll();
}

$titulo = 'Contagem de inventário';
include __DIR__ . '/includes/header.php';
?>
<form method="get" class="card form">
  <p class="muted">Escolhe a zona a contar. Depois indica a quantidade contada de cada produto; só os campos preenchidos são ajustados.</p>
  <div class="row">
    <label>Armazém<select name="armazem" id="armazem_id"><option value="">— escolher —</option>
      <?php foreach ($armazens as $a): ?><option value="<?= $a['id'] ?>" <?= $aid === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['nome']) ?></option><?php endforeach; ?></select></label>
    <label>Zona<select name="zona" id="zona_id" data-zona-de="armazem_id" data-selected="<?= $zid ?>"><option value="">—</option></select></label>
  </div>
  <?= zonas_json($pdo) ?>
  <div class="actions"><button class="btn ghost">Abrir contagem</button></div>
</form>

<?php if ($aid && $zid): ?>
<form method="post" class="card">
  <?= csrf_field() ?><input type="hidden" name="armazem_id" value="<?= $aid ?>"><input type="hidden" name="zona_id" value="<?= $zid ?>">
  <table>
    <thead><tr><th>Produto</th><th class="num">No sistema</th><th class="num">Contado</th></tr></thead>
    <tbody>
    <?php foreach ($produtos as $p): ?>
      <tr><td><?= e($p['referencia']) ?> · <?= e($p['nome']) ?></td><td class="num"><?= (int)$p['sistema'] ?></td>
          <td class="num"><input class="peq" type="number" min="0" name="contagem[<?= $p['id'] ?>]" placeholder="—"></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <div class="row" style="margin-top:16px">
    <label>Motivo do ajuste (obrigatório)
      <select name="motivo" required><option value="">— escolher —</option>
        <?php foreach (MOTIVOS_AJUSTE as $m): ?><option><?= e($m) ?></option><?php endforeach; ?></select></label>
    <label>Nota (opcional)<input name="nota" maxlength="255" placeholder="Ex.: contagem de fim de ano"></label>
  </div>
  <div class="actions"><button class="btn" data-confirm-btn="Aplicar os ajustes à base de dados?">Aplicar contagem</button></div>
</form>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
