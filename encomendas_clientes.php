<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
$pdo = db();
$gere = pode_gerir_produtos();

$migrado = (bool)$pdo->query("SHOW TABLES LIKE 'encomendas_clientes'")->fetch();
$encs = []; $pagina = $paginas = 1;
$estF = $_GET['estado'] ?? '';
if ($migrado) {
    $where = isset(ESTADOS_ENC_CLI[$estF]) ? 'WHERE e.estado = ?' : '';
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM encomendas_clientes e $where");
    $cnt->execute($where ? [$estF] : []);
    [$pagina, $paginas, $off] = paginar((int)$cnt->fetchColumn(), 15);
    $st = $pdo->prepare("SELECT e.*, c.nome AS cliente, u.nome AS criador,
                                (SELECT COUNT(*) FROM encomenda_cliente_linhas l WHERE l.encomenda_id = e.id) AS n_linhas,
                                (SELECT COALESCE(SUM(l.quantidade * l.preco_venda),0) FROM encomenda_cliente_linhas l WHERE l.encomenda_id = e.id) AS total
                         FROM encomendas_clientes e JOIN empresas c ON c.id = e.empresa_id JOIN utilizadores u ON u.id = e.criado_por
                         $where ORDER BY e.id DESC LIMIT 15 OFFSET " . (int)$off);
    $st->execute($where ? [$estF] : []);
    $encs = $st->fetchAll();
}

$titulo = 'Encomendas de clientes';
include __DIR__ . '/includes/header.php';
?>
<?php if (!$migrado): ?>
  <div class="flash erro">Falta criar as tabelas. Executa: <code>sudo mysql stocks &lt; sql/migracao_encomendas_clientes.sql</code></div>
<?php else: ?>
<form method="get" class="toolbar">
  <select name="estado" onchange="this.form.submit()"><option value="">Todos os estados</option>
    <?php foreach (ESTADOS_ENC_CLI as $k => $v): ?><option value="<?= $k ?>" <?= $estF === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
  </select>
  <?php if ($gere): ?><a class="btn" href="encomenda_cliente_form.php">+ Nova encomenda de cliente</a><?php endif; ?>
</form>
<div class="card table-wrap">
<table>
  <thead><tr><th>Nº</th><th>Cliente</th><th>Estado</th><th class="num">Linhas</th><th class="num">Total</th><th>Criada</th><th>Entrega prevista</th><th>Por</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($encs as $e): ?>
    <tr><td>#<?= $e['id'] ?></td><td><?= e($e['cliente']) ?></td>
        <td><span class="tag <?= TAG_ENC_CLI[$e['estado']] ?>"><?= ESTADOS_ENC_CLI[$e['estado']] ?></span></td>
        <td class="num"><?= $e['n_linhas'] ?></td><td class="num"><?= eur($e['total']) ?></td>
        <td><?= data_pt($e['criado_em']) ?></td><td><?= !empty($e['data_entrega']) ? e(date('d/m/Y', strtotime($e['data_entrega']))) : '—' ?></td><td><?= e($e['criador']) ?></td>
        <td class="acoes"><a href="encomenda_cliente_ver.php?id=<?= $e['id'] ?>">Abrir</a><?php if ($e['estado'] !== 'cancelada'): ?> <a href="nota_encomenda.php?tipo=cliente&id=<?= $e['id'] ?>" target="_blank" title="Nota de encomenda (PDF)">🧾 Nota</a><?php endif; ?></td></tr>
  <?php endforeach; if (!$encs): ?><tr><td colspan="9" class="muted">Ainda não há encomendas de clientes.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?= render_paginacao($pagina, $paginas) ?>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
