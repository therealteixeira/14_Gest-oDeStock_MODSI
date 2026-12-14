<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_role(['gestor', 'admin']);
$pdo = db();

$campos = ['nome', 'nif', 'tipo', 'contacto', 'email', 'telefone', 'morada', 'codigo_postal', 'localidade', 'observacoes'];
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$emp = array_fill_keys($campos, '');
$emp['tipo'] = 'fornecedor';
if ($id) {
    $st = $pdo->prepare('SELECT * FROM empresas WHERE id = ?');
    $st->execute([$id]);
    $emp = $st->fetch() ?: redirect('empresas.php');
}
$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($campos as $c) $emp[$c] = trim($_POST[$c] ?? '');

    if ($emp['nome'] === '') $erro = 'O nome da empresa é obrigatório.';
    elseif (!in_array($emp['tipo'], ['fornecedor', 'cliente', 'ambos'], true)) $erro = 'Tipo inválido.';
    elseif ($emp['nif'] !== '' && !preg_match('/^\d{9}$/', $emp['nif'])) $erro = 'O NIF deve ter 9 dígitos.';
    elseif ($emp['email'] !== '' && !filter_var($emp['email'], FILTER_VALIDATE_EMAIL)) $erro = 'Email inválido.';
    else {
        $v = array_map(fn($c) => $emp[$c] === '' ? null : $emp[$c], $campos);
        $v[0] = $emp['nome']; $v[2] = $emp['tipo'];
        try {
            if ($id) {
                $pdo->prepare('UPDATE empresas SET nome=?,nif=?,tipo=?,contacto=?,email=?,telefone=?,morada=?,codigo_postal=?,localidade=?,observacoes=? WHERE id=?')
                    ->execute([...$v, $id]);
            } else {
                $pdo->prepare('INSERT INTO empresas (nome,nif,tipo,contacto,email,telefone,morada,codigo_postal,localidade,observacoes) VALUES (?,?,?,?,?,?,?,?,?,?)')
                    ->execute($v);
            }
            auditar($id ? 'editar' : 'criar', 'empresa', $id ?: (int)$pdo->lastInsertId(), $emp['nome']);
            flash('Empresa guardada.');
            redirect('empresas.php');
        } catch (PDOException $ex) {
            $erro = $ex->getCode() === '23000' ? 'Já existe uma empresa com esse NIF.' : 'Erro ao guardar a empresa.';
        }
    }
}

$titulo = $id ? 'Editar empresa' : 'Nova empresa';
include __DIR__ . '/includes/header.php';
?>
<?php if ($erro): ?><div class="flash erro"><?= e($erro) ?></div><?php endif; ?>
<form method="post" class="card form">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <div class="row">
    <label>Nome da empresa<input name="nome" required maxlength="120" value="<?= e($emp['nome']) ?>"></label>
    <label>NIF<input name="nif" maxlength="9" inputmode="numeric" value="<?= e($emp['nif']) ?>"></label>
    <label>Tipo
      <select name="tipo">
        <option value="fornecedor" <?= $emp['tipo'] === 'fornecedor' ? 'selected' : '' ?>>Fornecedor</option>
        <option value="cliente" <?= $emp['tipo'] === 'cliente' ? 'selected' : '' ?>>Cliente</option>
        <option value="ambos" <?= $emp['tipo'] === 'ambos' ? 'selected' : '' ?>>Fornecedor e cliente</option>
      </select>
    </label>
  </div>
  <div class="row">
    <label>Pessoa de contacto<input name="contacto" maxlength="100" value="<?= e($emp['contacto']) ?>"></label>
    <label>Email<input type="email" name="email" maxlength="120" value="<?= e($emp['email']) ?>"></label>
    <label>Telefone<input name="telefone" maxlength="30" value="<?= e($emp['telefone']) ?>"></label>
  </div>
  <div class="row">
    <label>Morada<input name="morada" maxlength="200" value="<?= e($emp['morada']) ?>"></label>
    <label>Código postal<input name="codigo_postal" maxlength="12" placeholder="0000-000" value="<?= e($emp['codigo_postal']) ?>"></label>
    <label>Localidade<input name="localidade" maxlength="80" value="<?= e($emp['localidade']) ?>"></label>
  </div>
  <label>Observações<input name="observacoes" maxlength="255" value="<?= e($emp['observacoes']) ?>"></label>
  <div class="actions"><button class="btn">Guardar</button><a href="empresas.php">Cancelar</a></div>
</form>
<?php include __DIR__ . '/includes/footer.php'; ?>
