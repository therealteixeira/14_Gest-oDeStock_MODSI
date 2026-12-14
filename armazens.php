<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
$pdo = db();
$gere = pode_gerir_produtos();
$temTel = (bool)$pdo->query("SHOW COLUMNS FROM armazens LIKE 'telefone'")->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    require_role(['gestor', 'admin']);
    $acao = $_POST['acao'] ?? '';
    try {
        if ($acao === 'novo_armazem') {
            $nome = trim($_POST['nome'] ?? '');
            if ($nome === '') throw new RuntimeException('O nome do armazém é obrigatório.');
            $n = (int)($_POST['num_zonas'] ?? 0);
            if ($n < 1 || $n > 100) throw new RuntimeException('Indica entre 1 e 100 zonas.');
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO armazens (nome, morada) VALUES (?, ?)')->execute([$nome, trim($_POST['morada'] ?? '') ?: null]);
            $novoId = (int)$pdo->lastInsertId();
            if ($temTel) $pdo->prepare('UPDATE armazens SET telefone = ? WHERE id = ?')->execute([trim($_POST['telefone'] ?? '') ?: null, $novoId]);
            gerar_zonas($pdo, $novoId, $n);
            $pdo->commit();
            auditar('criar', 'armazem', $novoId, "$nome com $n zonas");
            flash("Armazém criado com $n zonas (Z1 a Z$n).");
        } elseif ($acao === 'nova_zona') {
            $nome = trim($_POST['nome'] ?? '');
            $aid = (int)($_POST['armazem_id'] ?? 0);
            if ($nome === '' || $aid <= 0) throw new RuntimeException('O nome da zona é obrigatório.');
            $pdo->prepare('INSERT INTO zonas (armazem_id, nome, descricao) VALUES (?, ?, ?)')
                ->execute([$aid, $nome, trim($_POST['descricao'] ?? '') ?: null]);
            auditar('criar', 'zona', (int)$pdo->lastInsertId(), "$nome no armazém #$aid");
            flash('Zona adicionada.');
        } elseif ($acao === 'toggle_armazem') {
            $pdo->prepare('UPDATE armazens SET ativo = 1 - ativo WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
            auditar('alternar_estado', 'armazem', (int)($_POST['id'] ?? 0));
            flash('Estado do armazém atualizado.');
        } elseif ($acao === 'toggle_zona') {
            $pdo->prepare('UPDATE zonas SET ativo = 1 - ativo WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
            auditar('alternar_estado', 'zona', (int)($_POST['id'] ?? 0));
            flash('Estado da zona atualizado.');
        }
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash($ex->getMessage(), 'erro');
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash($ex->getCode() === '23000' ? 'Já existe um registo com esse nome.' : 'Erro ao guardar.', 'erro');
    }
    redirect('armazens.php');
}

$armazens = $pdo->query('SELECT * FROM armazens ORDER BY ativo DESC, nome')->fetchAll();
$zonas = [];
foreach ($pdo->query('SELECT * FROM zonas ORDER BY ativo DESC, nome')->fetchAll() as $z) $zonas[$z['armazem_id']][] = $z;

$titulo = 'Armazéns e zonas';
include __DIR__ . '/includes/header.php';
?>
<?php if ($gere): ?>
<form method="post" class="card form">
  <h3>Novo armazém</h3>
  <?= csrf_field() ?><input type="hidden" name="acao" value="novo_armazem">
  <div class="row">
    <label>Nome do armazém<input name="nome" required maxlength="100" placeholder="Ex.: Armazém Norte"></label>
    <label>Quantas zonas?<input type="number" name="num_zonas" min="1" max="100" value="4" required><small class="muted">Cria automaticamente Z1, Z2, Z3…</small></label>
  </div>
  <div class="row">
    <label>Morada (opcional)<input name="morada" maxlength="200" placeholder="Ex.: Rua Dr. António Bernardino de Almeida, 431, Porto"></label>
    <?php if ($temTel): ?><label>Telefone (opcional)<input name="telefone" maxlength="30" placeholder="Ex.: +351 228 340 500"></label><?php endif; ?>
  </div>
  <div class="actions"><button class="btn">Criar armazém</button></div>
</form>
<?php endif; ?>

<?php foreach ($armazens as $a): ?>
<section class="card <?= $a['ativo'] ? '' : 'inativo' ?>">
  <div class="card-head">
    <div>
      <h3><?= e($a['nome']) ?> <span class="tag <?= $a['ativo'] ? 'ok' : 'bad' ?>"><?= $a['ativo'] ? 'Ativo' : 'Desativado' ?></span></h3>
      <?php $zs = $zonas[$a['id']] ?? []; ?>
      <small class="muted"><?= count($zs) ?> zona<?= count($zs) === 1 ? '' : 's' ?></small>
      <?php if (!empty($a['morada']) || !empty($a['telefone'])): ?>
        <p class="muted">📍 <?= e($a['morada'] ?? '') ?><?= !empty($a['telefone']) ? ' · 📞 ' . e($a['telefone']) : '' ?></p>
      <?php endif; ?>
      <div class="chips"><?php foreach ($zs as $z): ?><span class="chip <?= $z['ativo'] ? '' : 'off' ?>"><?= e($z['nome']) ?></span><?php endforeach; ?></div>
    </div>
    <?php if ($gere): ?>
    <div class="acoes">
      <a href="armazem_form.php?id=<?= $a['id'] ?>">Editar</a>
      <form method="post" data-confirm="<?= $a['ativo'] ? 'Desativar este armazém?' : 'Reativar este armazém?' ?>">
        <?= csrf_field() ?><input type="hidden" name="acao" value="toggle_armazem"><input type="hidden" name="id" value="<?= $a['id'] ?>">
        <button class="link"><?= $a['ativo'] ? 'Desativar' : 'Reativar' ?></button>
      </form>
    </div>
    <?php endif; ?>
  </div>

  <table>
    <thead><tr><th>Zona</th><th>Descrição</th><th>Estado</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($zonas[$a['id']] ?? [] as $z): ?>
      <tr class="<?= $z['ativo'] ? '' : 'inativo' ?>">
        <td><strong><?= e($z['nome']) ?></strong></td><td><?= e($z['descricao']) ?></td>
        <td><span class="tag <?= $z['ativo'] ? 'ok' : 'bad' ?>"><?= $z['ativo'] ? 'Ativa' : 'Desativada' ?></span></td>
        <td class="acoes">
          <?php if ($gere): ?>
            <a href="zona_form.php?id=<?= $z['id'] ?>">Editar</a>
            <form method="post">
              <?= csrf_field() ?><input type="hidden" name="acao" value="toggle_zona"><input type="hidden" name="id" value="<?= $z['id'] ?>">
              <button class="link"><?= $z['ativo'] ? 'Desativar' : 'Reativar' ?></button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; if (empty($zonas[$a['id']])): ?>
      <tr><td colspan="4" class="muted">Ainda sem zonas.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>

  <?php if ($gere && $a['ativo']): ?>
  <form method="post" class="inline-form">
    <?= csrf_field() ?><input type="hidden" name="acao" value="nova_zona"><input type="hidden" name="armazem_id" value="<?= $a['id'] ?>">
    <input name="nome" required maxlength="80" placeholder="Nova zona (ex.: C1)">
    <input name="descricao" maxlength="200" placeholder="Descrição (opcional)">
    <button class="btn ghost">+ Adicionar zona</button>
  </form>
  <?php endif; ?>
</section>
<?php endforeach; if (!$armazens): ?><p class="muted">Ainda não há armazéns.</p><?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
