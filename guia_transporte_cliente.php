<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_role(['gestor', 'admin']);
require_once __DIR__ . '/includes/pdf.php';
ob_start();   // assim um aviso do PHP não estraga o PDF

$pdo = db();
$id = (int)($_GET['id'] ?? 0);

$st = $pdo->prepare('SELECT e.*, f.nome AS f_nome, f.nif AS f_nif, f.morada AS f_morada, f.codigo_postal AS f_cp,
                            f.localidade AS f_loc, f.telefone AS f_tel, u.nome AS criador
                     FROM encomendas_clientes e
                     JOIN empresas f ON f.id = e.empresa_id
                     JOIN utilizadores u ON u.id = e.criado_por
                     WHERE e.id = ?');
$st->execute([$id]);
$enc = $st->fetch();
if (!$enc || $enc['estado'] === 'cancelada') {
    ob_end_clean();
    if (!empty($GLOBALS['GUIA_RETORNAR'])) return;   // chamada a partir de outra página (email)
    flash('Não é possível gerar a guia desta encomenda.', 'erro');
    redirect('encomendas_clientes.php');
}
$st = $pdo->prepare('SELECT l.quantidade, l.preco_venda AS preco_compra, p.referencia, p.nome
                     FROM encomenda_cliente_linhas l JOIN produtos p ON p.id = l.produto_id
                     WHERE l.encomenda_id = ? ORDER BY l.id');
$st->execute([$id]);
$linhas = $st->fetchAll();
if (!$linhas) {
    ob_end_clean();
    if (!empty($GLOBALS['GUIA_RETORNAR'])) return;
    flash('A encomenda não tem produtos.', 'erro');
    redirect('encomenda_cliente_ver.php?id=' . $id);
}

// ---------- cores e medidas ----------
$AZUL = [0.008, 0.102, 0.247];
$LAR = [1.0, 0.44, 0.02];
$CINZA = [0.42, 0.45, 0.50];
$CLARO = [0.96, 0.95, 0.93];
$BRANCO = [1, 1, 1];
$M = 40.0;
$pdf = new PdfSimples();
$R = $pdf->W - $M;
$LARG = $R - $M;
$limite = $pdf->H - 78;
$logo = __DIR__ . '/assets/img/logo.jpg';
$numero = 'GTC ' . date('Y') . '/' . str_pad((string)$id, 4, '0', STR_PAD_LEFT);

// ---------- página 1 ----------
$pdf->novaPagina();
$pdf->imagemJpeg($logo, $M, 32, 150);
$pdf->texto($R, 50, 'GUIA DE TRANSPORTE', 17, true, $AZUL, 'R');
$pdf->texto($R, 68, 'N.º ' . $numero, 11, true, $LAR, 'R');
$pdf->texto($R, 83, 'Emitida em ' . date('d/m/Y H:i'), 9, false, $CINZA, 'R');
$pdf->texto($M, 105, EMPRESA_NOME, 10, true, $AZUL);
$pdf->texto($M, 118, EMPRESA_MORADA, 8.5, false, $CINZA);
$pdf->texto($M, 130, 'Tel. ' . EMPRESA_TELEFONE, 8.5, false, $CINZA);
$pdf->linha($M, 146, $R, 146, 2, $LAR);

$caixa = function (float $x, float $w, string $titulo, array $linhasCx) use ($pdf, $CINZA, $CLARO) {
    $pdf->retangulo($x, 160, $w, 96, $CLARO);
    $pdf->texto($x + 10, 176, $titulo, 7.5, true, $CINZA);
    $yy = 192;
    $primeiro = true;
    foreach ($linhasCx as $ln) {
        foreach ($pdf->quebrar($ln, $w - 20, 9, $primeiro) as $q) {
            $pdf->texto($x + 10, $yy, $q, 9, $primeiro);
            $yy += 12;
            $primeiro = false;
        }
    }
};
$destinatario = array_values(array_filter([
    $enc['f_nome'],
    $enc['f_morada'],
    trim(($enc['f_cp'] ?? '') . ' ' . ($enc['f_loc'] ?? '')),
    trim(($enc['f_nif'] ? 'NIF ' . $enc['f_nif'] : '') . ($enc['f_nif'] && $enc['f_tel'] ? ' · ' : '') . ($enc['f_tel'] ? 'Tel. ' . $enc['f_tel'] : '')),
], fn($v) => trim((string)$v) !== ''));
$caixa($M, 250.28, 'EXPEDIDOR', [EMPRESA_NOME, EMPRESA_MORADA, 'Tel. ' . EMPRESA_TELEFONE]);
$caixa($M + 265, 250.28, 'DESTINATÁRIO / LOCAL DE DESCARGA', $destinatario);

$pdf->texto($M, 278, 'Encomenda de cliente:', 9, true);
$pdf->texto($M + 98, 278, '#' . $id . ' · criada em ' . date('d/m/Y', strtotime($enc['criado_em'])) . ' por ' . $enc['criador'], 9);
$pdf->texto($M, 302, 'Transportador:', 9, true);
$pdf->linha($M + 72, 304, $M + 250, 304, 0.6, $CINZA);
$pdf->texto($M + 265, 302, 'Matrícula:', 9, true);
$pdf->linha($M + 322, 304, $R, 304, 0.6, $CINZA);
$pdf->texto($M, 326, 'Início do transporte (data e hora):', 9, true);
$pdf->linha($M + 165, 328, $M + 340, 328, 0.6, $CINZA);

// ---------- páginas seguintes ----------
$novaPagina = function () use ($pdf, $logo, $numero, $M, $R, $AZUL, $CINZA, $LAR): float {
    $pdf->novaPagina();
    $pdf->imagemJpeg($logo, $M, 32, 100);
    $pdf->texto($R, 50, 'GUIA DE TRANSPORTE', 13, true, $AZUL, 'R');
    $pdf->texto($R, 64, $numero . ' (continuação)', 9, false, $CINZA, 'R');
    $pdf->linha($M, 84, $R, 84, 1.5, $LAR);
    return 100.0;
};

// colunas da tabela (x inicial e largura)
$cRef = [$M, 70.0];
$cDesc = [$M + 70, 215.0];
$cQtd = [$M + 285, 50.0];
$cPreco = [$M + 335, 80.0];
$cSub = [$M + 415, $LARG - 415];
$cabecalhoTabela = function (float $y) use ($pdf, $M, $LARG, $AZUL, $BRANCO, $cRef, $cDesc, $cQtd, $cPreco, $cSub) {
    $pdf->retangulo($M, $y, $LARG, 20, $AZUL);
    $pdf->texto($cRef[0] + 6, $y + 13, 'REF.', 8.5, true, $BRANCO);
    $pdf->texto($cDesc[0] + 6, $y + 13, 'PRODUTO', 8.5, true, $BRANCO);
    $pdf->texto($cQtd[0] + $cQtd[1] - 6, $y + 13, 'QTD.', 8.5, true, $BRANCO, 'R');
    $pdf->texto($cPreco[0] + $cPreco[1] - 6, $y + 13, 'PREÇO UN.', 8.5, true, $BRANCO, 'R');
    $pdf->texto($cSub[0] + $cSub[1] - 8, $y + 13, 'SUBTOTAL', 8.5, true, $BRANCO, 'R');
};

// ---------- tabela de produtos ----------
$y = 348.0;
$cabecalhoTabela($y);
$y += 20;
$totalUnid = 0;
$totalValor = 0.0;
foreach ($linhas as $i => $l) {
    $nomeLinhas = $pdf->quebrar($l['nome'], $cDesc[1] - 12, 9);
    $altura = max(22.0, count($nomeLinhas) * 11 + 11);
    if ($y + $altura > $limite) {
        $y = $novaPagina();
        $cabecalhoTabela($y);
        $y += 20;
    }
    if ($i % 2 === 1) $pdf->retangulo($M, $y, $LARG, $altura, $CLARO);
    $sub = $l['quantidade'] * $l['preco_compra'];
    $totalUnid += $l['quantidade'];
    $totalValor += $sub;
    $pdf->texto($cRef[0] + 6, $y + 14, $l['referencia'], 8.5);
    foreach ($nomeLinhas as $k => $q) $pdf->texto($cDesc[0] + 6, $y + 14 + $k * 11, $q, 9);
    $pdf->texto($cQtd[0] + $cQtd[1] - 6, $y + 14, (string)$l['quantidade'], 9, false, [0, 0, 0], 'R');
    $pdf->texto($cPreco[0] + $cPreco[1] - 6, $y + 14, eur($l['preco_compra']), 9, false, [0, 0, 0], 'R');
    $pdf->texto($cSub[0] + $cSub[1] - 8, $y + 14, eur($sub), 9, true, [0, 0, 0], 'R');
    $pdf->linha($M, $y + $altura, $R, $y + $altura, 0.4, [0.88, 0.86, 0.82]);
    $y += $altura;
}

// ---------- totais ----------
if ($y + 210 > $limite) $y = $novaPagina();
$y += 18;
$pdf->texto($M, $y + 14, count($linhas) . ' linha(s) · ' . $totalUnid . ' unidade(s)', 9, false, $CINZA);
$pdf->retangulo($R - 240, $y, 240, 38, $AZUL);
$pdf->texto($R - 228, $y + 23, 'VALOR FINAL', 9, true, $BRANCO);
$pdf->texto($R - 12, $y + 25, eur($totalValor), 14, true, $BRANCO, 'R');
$y += 62;

if (trim((string)$enc['notas']) !== '') {
    $pdf->texto($M, $y, 'Observações:', 9, true);
    $y += 13;
    foreach ($pdf->quebrar($enc['notas'], $LARG, 9) as $q) {
        $pdf->texto($M, $y, $q, 9);
        $y += 12;
    }
    $y += 8;
}

// ---------- assinaturas ----------
if ($y + 125 > $limite) $y = $novaPagina();
$y += 14;
$pdf->texto($M, $y, 'ASSINATURAS', 8, true, $CINZA);
$ys = $y + 72;
$pdf->linha($M, $ys, $M + 230, $ys, 0.8);
$pdf->linha($R - 230, $ys, $R, $ys, 0.8);
$pdf->texto($M, $ys + 13, 'Emitido por: ' . $enc['criador'], 8.5, true);
$pdf->texto($M, $ys + 25, 'Assinatura e carimbo da ' . EMPRESA_NOME, 8, false, $CINZA);
$pdf->texto($R - 230, $ys + 13, 'Transportador / Receção do cliente', 8.5, true);
$pdf->texto($R - 230, $ys + 25, 'Assinatura, nome legível e data', 8, false, $CINZA);

// ---------- rodapé em todas as páginas ----------
$totalPag = $pdf->numPaginas();
for ($p = 0; $p < $totalPag; $p++) {
    $pdf->irParaPagina($p);
    $pdf->linha($M, $pdf->H - 58, $R, $pdf->H - 58, 0.5, [0.85, 0.83, 0.80]);
    $pdf->texto($pdf->W / 2, $pdf->H - 44, EMPRESA_NOME . ' · ' . EMPRESA_MORADA . ' · Tel. ' . EMPRESA_TELEFONE, 8, false, $CINZA, 'C');
    $pdf->texto($M, $pdf->H - 28, 'Documento interno de acompanhamento · sem valor fiscal', 7.5, false, $CINZA);
    $pdf->texto($R, $pdf->H - 28, 'Página ' . ($p + 1) . '/' . $totalPag, 7.5, false, $CINZA, 'R');
}

$bin = $pdf->saida();
ob_end_clean();
if (!empty($GLOBALS['GUIA_RETORNAR'])) { $GLOBALS['GUIA_BIN'] = $bin; return; }   // para anexar ao email
auditar('gerar_guia', 'encomenda_cliente', $id, $numero);
header('Content-Type: application/pdf');
header('Content-Length: ' . strlen($bin));
header('Content-Disposition: inline; filename="guia_transporte_cliente_' . str_pad((string)$id, 4, '0', STR_PAD_LEFT) . '.pdf"');
echo $bin;
