<?php
/**
 * Nota de encomenda (PDF) para encomendas a fornecedor ('fornecedor') e de clientes ('cliente').
 * Mostra numeração, produtos, valores sem IVA, IVA e total com IVA.
 * Os preços guardados na plataforma são tratados como SEM IVA; a taxa está em IVA_TAXA (config).
 */
require_once __DIR__ . '/pdf.php';

if (!defined('IVA_TAXA')) define('IVA_TAXA', 23);   // % — Portugal continental

/** Devolve [bin, numero, ficheiro], ou null se a encomenda não existir / estiver cancelada / não tiver linhas. */
function nota_encomenda_pdf(PDO $pdo, string $tipo, int $id): ?array
{
    $cli = $tipo === 'cliente';
    $tab = $cli ? 'encomendas_clientes' : 'encomendas';
    $st = $pdo->prepare("SELECT e.*, f.nome AS f_nome, f.nif AS f_nif, f.morada AS f_morada, f.codigo_postal AS f_cp,
                                f.localidade AS f_loc, f.telefone AS f_tel, f.email AS f_email, u.nome AS criador
                         FROM $tab e JOIN empresas f ON f.id = e.empresa_id JOIN utilizadores u ON u.id = e.criado_por WHERE e.id = ?");
    $st->execute([$id]);
    $enc = $st->fetch();
    if (!$enc || $enc['estado'] === 'cancelada') return null;
    $st = $pdo->prepare($cli
        ? 'SELECT l.quantidade, l.preco_venda AS preco, p.referencia, p.nome FROM encomenda_cliente_linhas l JOIN produtos p ON p.id = l.produto_id WHERE l.encomenda_id = ? ORDER BY l.id'
        : 'SELECT l.quantidade, l.preco_compra AS preco, p.referencia, p.nome FROM encomenda_linhas l JOIN produtos p ON p.id = l.produto_id WHERE l.encomenda_id = ? ORDER BY l.id');
    $st->execute([$id]);
    $linhas = $st->fetchAll();
    if (!$linhas) return null;

    $AZUL = [0.008, 0.102, 0.247]; $LAR = [1.0, 0.44, 0.02]; $CINZA = [0.42, 0.45, 0.50]; $CLARO = [0.96, 0.95, 0.93]; $BRANCO = [1, 1, 1];
    $M = 40.0;
    $pdf = new PdfSimples();
    $R = $pdf->W - $M; $LARG = $R - $M; $limite = $pdf->H - 78;
    $logo = __DIR__ . '/../assets/img/logo.jpg';
    $ano = date('Y', strtotime($enc['criado_em']));
    $numero = ($cli ? 'NEC ' : 'NEF ') . $ano . '/' . str_pad((string)$id, 4, '0', STR_PAD_LEFT);
    $estado = ($cli ? ESTADOS_ENC_CLI : ESTADOS_ENC)[$enc['estado']] ?? $enc['estado'];
    $iva = (float)IVA_TAXA;

    $pdf->novaPagina();
    if (is_file($logo)) $pdf->imagemJpeg($logo, $M, 32, 150);
    $pdf->texto($R, 50, 'NOTA DE ENCOMENDA', 17, true, $AZUL, 'R');
    $pdf->texto($R, 68, 'N.º ' . $numero, 11, true, $LAR, 'R');
    $pdf->texto($R, 83, ($cli ? 'Encomenda de cliente' : 'Encomenda a fornecedor') . ' #' . $id . ' · ' . $estado, 9, false, $CINZA, 'R');
    $pdf->texto($M, 105, EMPRESA_NOME, 10, true, $AZUL);
    $pdf->texto($M, 118, EMPRESA_MORADA, 8.5, false, $CINZA);
    $pdf->texto($M, 130, 'Tel. ' . EMPRESA_TELEFONE, 8.5, false, $CINZA);
    $pdf->linha($M, 146, $R, 146, 2, $LAR);

    $caixa = function (float $x, float $w, string $titulo, array $ls) use ($pdf, $CINZA, $CLARO) {
        $pdf->retangulo($x, 160, $w, 96, $CLARO);
        $pdf->texto($x + 10, 176, $titulo, 7.5, true, $CINZA);
        $yy = 192; $primeiro = true;
        foreach ($ls as $ln) foreach ($pdf->quebrar($ln, $w - 20, 9, $primeiro) as $q) {
            $pdf->texto($x + 10, $yy, $q, 9, $primeiro); $yy += 12; $primeiro = false;
        }
    };
    $outra = array_values(array_filter([
        $enc['f_nome'], $enc['f_morada'], trim(($enc['f_cp'] ?? '') . ' ' . ($enc['f_loc'] ?? '')),
        trim(($enc['f_nif'] ? 'NIF ' . $enc['f_nif'] : '') . ($enc['f_nif'] && $enc['f_tel'] ? ' · ' : '') . ($enc['f_tel'] ? 'Tel. ' . $enc['f_tel'] : '')),
    ], fn($v) => trim((string)$v) !== ''));
    $nossa = [EMPRESA_NOME, EMPRESA_MORADA, 'Tel. ' . EMPRESA_TELEFONE];
    $caixa($M, 250.28, $cli ? 'CLIENTE' : 'FORNECEDOR', $outra);
    $caixa($M + 265, 250.28, $cli ? 'VENDEDOR' : 'COMPRADOR / LOCAL DE ENTREGA', $nossa);
    $pdf->texto($M, 278, 'Encomenda:', 9, true);
    $pdf->texto($M + 58, 278, '#' . $id . ' · criada em ' . date('d/m/Y', strtotime($enc['criado_em'])), 9);
    if (!empty($enc['data_entrega'])) {
        $pdf->retangulo($R - 215, 270, 215, 20, $LAR);
        $pdf->texto($R - 207, 283, 'ENTREGA PREVISTA', 7.5, true, $BRANCO);
        $pdf->texto($R - 8, 283, data_entrega_pt($enc['data_entrega']), 8.5, true, $BRANCO, 'R');
    }

    $novaPagina = function () use ($pdf, $logo, $numero, $M, $R, $AZUL, $CINZA, $LAR): float {
        $pdf->novaPagina();
        if (is_file($logo)) $pdf->imagemJpeg($logo, $M, 32, 100);
        $pdf->texto($R, 50, 'NOTA DE ENCOMENDA', 13, true, $AZUL, 'R');
        $pdf->texto($R, 64, $numero . ' (continuação)', 9, false, $CINZA, 'R');
        $pdf->linha($M, 84, $R, 84, 1.5, $LAR);
        return 100.0;
    };

    // colunas: Ref | Produto | Qtd | Preço un. | IVA | Total s/ IVA | Total c/ IVA
    $cRef = [$M, 62.0]; $cDesc = [$M + 62, 150.0]; $cQtd = [$M + 212, 32.0]; $cPreco = [$M + 244, 66.0];
    $cIva = [$M + 310, 36.0]; $cSem = [$M + 346, 78.0]; $cCom = [$M + 424, $LARG - 424];
    $cab = function (float $y) use ($pdf, $M, $LARG, $AZUL, $BRANCO, $cRef, $cDesc, $cQtd, $cPreco, $cIva, $cSem, $cCom) {
        $pdf->retangulo($M, $y, $LARG, 28, $AZUL);
        $r = fn(array $c, string $t, float $yy) => $pdf->texto($c[0] + $c[1] - 5, $yy, $t, 7.5, true, $BRANCO, 'R');
        $pdf->texto($cRef[0] + 5, $y + 17, 'REF.', 7.5, true, $BRANCO);
        $pdf->texto($cDesc[0] + 5, $y + 17, 'PRODUTO', 7.5, true, $BRANCO);
        $r($cQtd, 'QTD.', $y + 17);
        $r($cPreco, 'PREÇO UN.', $y + 12); $r($cPreco, 's/ IVA', $y + 22);
        $r($cIva, 'IVA', $y + 17);
        $r($cSem, 'TOTAL', $y + 12); $r($cSem, 's/ IVA', $y + 22);
        $r($cCom, 'TOTAL', $y + 12); $r($cCom, 'c/ IVA', $y + 22);
    };
    $y = 300.0; $cab($y); $y += 28;
    $totalUnid = 0; $totSem = 0.0; $totCom = 0.0;
    foreach ($linhas as $i => $l) {
        $nomeL = $pdf->quebrar($l['nome'], $cDesc[1] - 10, 8.5);
        $alt = max(22.0, count($nomeL) * 11 + 11);
        if ($y + $alt > $limite) { $y = $novaPagina(); $cab($y); $y += 28; }
        if ($i % 2 === 1) $pdf->retangulo($M, $y, $LARG, $alt, $CLARO);
        $sem = round($l['quantidade'] * $l['preco'], 2); $com = round($sem * (1 + $iva / 100), 2);
        $pdf->texto($cRef[0] + 5, $y + 14, $l['referencia'], 8, true);
        foreach ($nomeL as $k => $q) $pdf->texto($cDesc[0] + 5, $y + 14 + $k * 11, $q, 8.5);
        $pdf->texto($cQtd[0] + $cQtd[1] - 5, $y + 14, (string)$l['quantidade'], 8.5, false, [0, 0, 0], 'R');
        $pdf->texto($cPreco[0] + $cPreco[1] - 5, $y + 14, eur($l['preco']), 8.5, false, [0, 0, 0], 'R');
        $pdf->texto($cIva[0] + $cIva[1] - 5, $y + 14, rtrim(rtrim(number_format($iva, 2, ',', ''), '0'), ',') . '%', 8.5, false, [0, 0, 0], 'R');
        $pdf->texto($cSem[0] + $cSem[1] - 5, $y + 14, eur($sem), 8.5, false, [0, 0, 0], 'R');
        $pdf->texto($cCom[0] + $cCom[1] - 5, $y + 14, eur($com), 8.5, true, [0, 0, 0], 'R');
        $y += $alt; $totalUnid += (int)$l['quantidade']; $totSem += $sem; $totCom += $com;
    }
    $pdf->linha($M, $y, $R, $y, 0.8, $CINZA);

    // resumo de valores
    // totais = soma das linhas, para o resumo bater certo com a tabela
    $totSem = round($totSem, 2); $totCom = round($totCom, 2); $valIva = round($totCom - $totSem, 2);
    if ($y + 190 > $limite) $y = $novaPagina();
    $y += 16;
    $pdf->texto($M, $y + 12, count($linhas) . ' linha(s) · ' . $totalUnid . ' unidade(s)', 9, false, $CINZA);
    $bx = $R - 260;
    $pdf->retangulo($bx, $y, 260, 78, $CLARO);
    $pdf->texto($bx + 12, $y + 20, 'Total sem IVA', 9);
    $pdf->texto($R - 12, $y + 20, eur($totSem), 9, false, [0, 0, 0], 'R');
    $pdf->texto($bx + 12, $y + 38, 'IVA (' . rtrim(rtrim(number_format($iva, 2, ',', ''), '0'), ',') . '%)', 9);
    $pdf->texto($R - 12, $y + 38, eur($valIva), 9, false, [0, 0, 0], 'R');
    $pdf->linha($bx + 12, $y + 47, $R - 12, $y + 47, 0.5, $CINZA);
    $pdf->retangulo($bx, $y + 52, 260, 30, $AZUL);
    $pdf->texto($bx + 12, $y + 72, 'TOTAL COM IVA', 9, true, $BRANCO);
    $pdf->texto($R - 12, $y + 74, eur($totCom), 13, true, $BRANCO, 'R');
    $y += 104;

    if (trim((string)$enc['notas']) !== '') {
        $pdf->texto($M, $y, 'Observações:', 9, true); $y += 13;
        foreach ($pdf->quebrar($enc['notas'], $LARG, 9) as $q) { $pdf->texto($M, $y, $q, 9); $y += 12; }
        $y += 8;
    }
    if ($y + 60 > $limite) $y = $novaPagina();
    $pdf->texto($M, $y + 10, 'Preços unitários sem IVA. IVA calculado à taxa de ' . rtrim(rtrim(number_format($iva, 2, ',', ''), '0'), ',') . '%.', 8, false, $CINZA);
    $pdf->texto($M, $y + 22, 'Criada por: ' . $enc['criador'] . ' · emitida em ' . date('d/m/Y H:i'), 8, false, $CINZA);

    $n = $pdf->numPaginas();
    for ($p = 0; $p < $n; $p++) {
        $pdf->irParaPagina($p);
        $pdf->linha($M, $pdf->H - 58, $R, $pdf->H - 58, 0.5, [0.85, 0.83, 0.80]);
        $pdf->texto($pdf->W / 2, $pdf->H - 44, EMPRESA_NOME . ' · ' . EMPRESA_MORADA . ' · Tel. ' . EMPRESA_TELEFONE, 8, false, $CINZA, 'C');
        $pdf->texto($M, $pdf->H - 28, 'Documento de encomenda · sem valor fiscal', 7.5, false, $CINZA);
        $pdf->texto($R, $pdf->H - 28, 'Página ' . ($p + 1) . '/' . $n, 7.5, false, $CINZA, 'R');
    }
    return ['bin' => $pdf->saida(), 'numero' => $numero, 'ficheiro' => 'nota_encomenda_' . ($cli ? 'cliente_' : 'fornecedor_') . str_pad((string)$id, 4, '0', STR_PAD_LEFT) . '.pdf'];
}

/** Anexo pronto a enviar por email (ou [] se não for possível gerar). */
function nota_encomenda_anexo(PDO $pdo, string $tipo, int $id): array
{
    try {
        $r = nota_encomenda_pdf($pdo, $tipo, $id);
        return $r ? [['nome' => $r['ficheiro'], 'mime' => 'application/pdf', 'dados' => $r['bin']]] : [];
    } catch (Throwable $e) { return []; }
}
