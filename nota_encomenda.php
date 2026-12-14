<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
require_once __DIR__ . '/includes/nota_encomenda.php';
ob_start();   // evita que qualquer aviso do PHP estrague o ficheiro PDF
$tipo = ($_GET['tipo'] ?? '') === 'cliente' ? 'cliente' : 'fornecedor';
$id = (int)($_GET['id'] ?? 0);
$r = nota_encomenda_pdf(db(), $tipo, $id);
if (!$r) {
    ob_end_clean();
    flash('Não é possível gerar a nota desta encomenda (cancelada ou sem produtos).', 'erro');
    redirect($tipo === 'cliente' ? 'encomendas_clientes.php' : 'encomendas.php');
}
auditar('gerar_nota', $tipo === 'cliente' ? 'encomenda_cliente' : 'encomenda', $id, $r['numero']);
ob_end_clean();
header('Content-Type: application/pdf');
header('Content-Length: ' . strlen($r['bin']));
header('Content-Disposition: inline; filename="' . $r['ficheiro'] . '"');
echo $r['bin'];
