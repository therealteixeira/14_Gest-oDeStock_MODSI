<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_role(['gestor', 'admin']);
$pdo = db();
$tipo = $_GET['tipo'] ?? '';

function num($v): string { return number_format((float)$v, 2, ',', ''); }

if ($tipo === 'inventario') {
    $cab = ['Referência', 'Código de barras', 'Produto', 'Categoria', 'Fornecedor', 'Preço compra', 'Preço venda', 'Margem %', 'Stock', 'Mínimo', 'Situação', 'Valor em stock (custo)', 'Ativo'];
    $rows = [];
    foreach ($pdo->query('SELECT p.*, c.nome AS categoria, f.nome AS fornecedor FROM produtos p
                          LEFT JOIN categorias c ON c.id = p.categoria_id LEFT JOIN empresas f ON f.id = p.fornecedor_id
                          ORDER BY p.nome') as $p) {
        [$sit] = situacao((int)$p['stock_atual'], (int)$p['stock_minimo']);
        $marg = $p['preco_unit'] > 0 ? (($p['preco_unit'] - $p['preco_compra']) / $p['preco_unit']) * 100 : 0;
        $rows[] = [$p['referencia'], $p['codigo_barras'], $p['nome'], $p['categoria'], $p['fornecedor'], num($p['preco_compra']),
                   num($p['preco_unit']), num($marg), $p['stock_atual'], $p['stock_minimo'], $sit,
                   num($p['stock_atual'] * $p['preco_compra']), $p['ativo'] ? 'Sim' : 'Não'];
    }
    $ficheiro = 'inventario';
} elseif ($tipo === 'stock_local') {
    $cab = ['Referência', 'Produto', 'Armazém', 'Zona', 'Quantidade'];
    $rows = $pdo->query('SELECT p.referencia, p.nome, a.nome, z.nome, s.quantidade FROM stock_local s
                         JOIN produtos p ON p.id = s.produto_id JOIN armazens a ON a.id = s.armazem_id JOIN zonas z ON z.id = s.zona_id
                         WHERE s.quantidade <> 0 ORDER BY p.nome, a.nome, z.nome')->fetchAll(PDO::FETCH_NUM);
    $ficheiro = 'stock_por_zona';
} elseif ($tipo === 'movimentos') {
    $de = $_GET['de'] ?? ''; $ate = $_GET['ate'] ?? '';
    $sql = 'SELECT m.criado_em, p.referencia, p.nome, m.tipo, m.quantidade, a.nome AS armazem, z.nome AS zona,
                   ad.nome AS armazem_dest, zd.nome AS zona_dest, e.nome AS empresa, m.motivo, u.nome AS utilizador, m.observacoes
            FROM movimentos m JOIN produtos p ON p.id = m.produto_id JOIN utilizadores u ON u.id = m.utilizador_id
            LEFT JOIN armazens a ON a.id = m.armazem_id LEFT JOIN zonas z ON z.id = m.zona_id
            LEFT JOIN armazens ad ON ad.id = m.armazem_destino_id LEFT JOIN zonas zd ON zd.id = m.zona_destino_id
            LEFT JOIN empresas e ON e.id = m.empresa_id WHERE 1=1';
    $par = [];
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $de))  { $sql .= ' AND m.criado_em >= ?'; $par[] = "$de 00:00:00"; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $ate)) { $sql .= ' AND m.criado_em <= ?'; $par[] = "$ate 23:59:59"; }
    $st = $pdo->prepare($sql . ' ORDER BY m.id DESC');
    $st->execute($par);
    $cab = ['Data', 'Referência', 'Produto', 'Tipo', 'Quantidade', 'Armazém', 'Zona', 'Armazém destino', 'Zona destino', 'Empresa', 'Motivo', 'Utilizador', 'Observações'];
    $rows = [];
    foreach ($st->fetchAll(PDO::FETCH_NUM) as $r) { $r[3] = TIPOS_MOV[$r[3]] ?? $r[3]; $rows[] = $r; }
    $ficheiro = 'movimentos';
} else {
    flash('Exportação inválida.', 'erro');
    redirect('index.php');
}

auditar('exportar', 'csv', null, $tipo);
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $ficheiro . '_' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, $cab, ';');
foreach ($rows as $r) fputcsv($out, $r, ';');
fclose($out);
