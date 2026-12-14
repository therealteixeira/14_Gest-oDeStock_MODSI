<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_role(['admin']);
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    if ($id === (int)user()['id']) {
        flash('Não podes desativar a tua própria conta.', 'erro');
    } else {
        $pdo->prepare('UPDATE utilizadores SET ativo = 1 - ativo WHERE id = ?')->execute([$id]);
        auditar('alternar_estado', 'utilizador', $id);
        flash('Acesso atualizado.');
    }
    redirect('utilizadores.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
}

$temArm = (bool)$pdo->query("SHOW COLUMNS FROM utilizadores LIKE 'armazem_id'")->fetch();
// Filtros: armazém / escritório, perfil e pesquisa por nome ou email
$fArm = $_GET['armazem'] ?? '';          // '' = todos, 'nenhum' = sem local, número = id do armazém/escritório
$fPerfil = $_GET['perfil'] ?? '';
$fQ = trim($_GET['q'] ?? '');
$armazensLst = $temArm ? $pdo->query('SELECT id, nome FROM armazens ORDER BY ativo DESC, nome')->fetchAll() : [];
$where = []; $par = [];
if ($temArm && $fArm === 'nenhum') $where[] = 'u.armazem_id IS NULL';
elseif ($temArm && ctype_digit((string)$fArm)) { $where[] = 'u.armazem_id = ?'; $par[] = (int)$fArm; }
if ($fPerfil !== '' && isset(PERFIS[$fPerfil])) { $where[] = 'u.perfil = ?'; $par[] = $fPerfil; }
if ($fQ !== '') { $where[] = '(u.nome LIKE ? OR u.email LIKE ?)'; $par[] = "%$fQ%"; $par[] = "%$fQ%"; }
$st = $pdo->prepare('SELECT u.id,u.nome,u.email,u.perfil,u.ativo,u.criado_em,' . ($temArm ? 'a.nome AS armazem' : 'NULL AS armazem') . ' FROM utilizadores u ' . ($temArm ? 'LEFT JOIN armazens a ON a.id = u.armazem_id ' : '')
    . ($where ? 'WHERE ' . implode(' AND ', $where) . ' ' : '') . 'ORDER BY u.ativo DESC, u.nome');
$st->execute($par);
$lista = $st->fetchAll();
$filtrado = $fArm !== '' || $fPerfil !== '' || $fQ !== '';
$titulo = 'Gestão de acessos';
include __DIR__ . '/includes/header.php';
?>
<form method="get" class="toolbar wrap">
  <input type="search" name="q" value="<?= e($fQ) ?>" placeholder="Nome ou email…">
  <?php if ($temArm): ?>
  <select name="armazem" onchange="this.form.submit()"><option value="">Todos os armazéns e escritórios</option>
    <?php foreach ($armazensLst as $a): ?><option value="<?= $a['id'] ?>" <?= (string)$fArm === (string)$a['id'] ? 'selected' : '' ?>><?= e($a['nome']) ?></option><?php endforeach; ?>
    <option value="nenhum" <?= $fArm === 'nenhum' ? 'selected' : '' ?>>Sem local atribuído</option>
  </select>
  <?php endif; ?>
  <select name="perfil" onchange="this.form.submit()"><option value="">Todos os perfis</option>
    <?php foreach (PERFIS as $k => $v): ?><option value="<?= e($k) ?>" <?= $fPerfil === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
  </select>
  <button class="btn ghost">Filtrar</button>
  <?php if ($filtrado): ?><a href="utilizadores.php">Limpar</a><?php endif; ?>
  <span class="muted" style="margin-left:auto"><?= count($lista) ?> utilizador<?= count($lista) === 1 ? '' : 'es' ?></span>
  <a class="btn" href="utilizador_form.php">+ Novo utilizador</a>
</form>
<div class="card table-wrap">
<table>
  <thead><tr><th>Nome</th><th>Email</th><th>Perfil</th><th>Armazém</th><th>Estado</th><th>Criado</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($lista as $u): ?>
    <tr class="<?= $u['ativo'] ? '' : 'inativo' ?>">
      <td><strong><?= e($u['nome']) ?></strong></td><td><?= e($u['email']) ?></td>
      <td><?= e(PERFIS[$u['perfil']]) ?></td>
      <td><?= e($u['armazem'] ?? '—') ?></td>
      <td><span class="tag <?= $u['ativo'] ? 'ok' : 'bad' ?>"><?= $u['ativo'] ? 'Ativo' : 'Desativado' ?></span></td>
      <td><?= data_pt($u['criado_em']) ?></td>
      <td class="acoes">
        <a href="utilizador_form.php?id=<?= $u['id'] ?>">Editar</a>
        <?php if ((int)$u['id'] !== (int)user()['id']): ?>
        <form method="post" data-confirm="<?= $u['ativo'] ? 'Desativar o acesso deste utilizador?' : 'Reativar este utilizador?' ?>">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= $u['id'] ?>">
          <button class="link"><?= $u['ativo'] ? 'Desativar' : 'Reativar' ?></button>
        </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$lista): ?><tr><td colspan="7" class="muted" style="text-align:center;padding:26px">Nenhum utilizador com estes filtros.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
