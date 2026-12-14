<?php

class PdfSimples
{
    public float $W = 595.28;
    public float $H = 841.89;
    private array $paginas = [];
    private int $atual = -1;
    private array $imagens = [];

    private const BASE_MAI = 'AAAAAAACEEEEIIIIDNOOOOO+OUUUUYPB';   // letras acentuadas 0xC0..0xDF -> letra base
    private const BASE_MIN = 'aaaaaaaceeeeiiiionooooo+oouuuuypy';   // 0xE0..0xFF

    // Larguras (1/1000 em) dos caracteres ASCII 32..126 da Helvetica e da Helvetica-Bold
    private static function tabela(bool $bold): array
    {
        if ($bold) {
            $partes = [
                [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278],
                array_fill(0, 10, 556),
                [333,333,584,584,584,611,975],
                [722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611],
                [333,278,333,584,556,333],
                [556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500],
                [389,280,389,584],
            ];
        } else {
            $partes = [
                [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278],
                array_fill(0, 10, 556),
                [278,278,584,584,584,556,1015],
                [667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611],
                [278,278,278,469,556,333],
                [556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500],
                [334,260,334,584],
            ];
        }
        return array_merge(...$partes);
    }

    private function enc(string $s): string
    {
        $c = @iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', $s);
        return $c === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $c;
    }

    private function esc(string $b): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $b);
    }

    private function rgb(array $c, bool $traco): string
    {
        return sprintf('%.3F %.3F %.3F %s', $c[0], $c[1], $c[2], $traco ? 'RG' : 'rg');
    }

    private function emit(string $s): void
    {
        if ($this->atual < 0) $this->novaPagina();
        $this->paginas[$this->atual] .= $s . "\n";
    }

    public function novaPagina(): void
    {
        $this->paginas[] = '';
        $this->atual = count($this->paginas) - 1;
    }

    public function numPaginas(): int { return count($this->paginas); }
    public function irParaPagina(int $i): void { $this->atual = $i; }

    /** Largura de um texto em pontos */
    public function larg(string $t, float $tam, bool $bold = false): float
    {
        $tab = self::tabela($bold);
        $b = $this->enc($t);
        $w = 0;
        for ($i = 0, $n = strlen($b); $i < $n; $i++) {
            $c = ord($b[$i]);
            if ($c >= 32 && $c <= 126) {
                $w += $tab[$c - 32];
            } elseif ($c >= 0xC0) {
                $base = $c < 0xE0 ? self::BASE_MAI[$c - 0xC0] : self::BASE_MIN[$c - 0xE0];
                $o = ord($base);
                $w += ($o >= 32 && $o <= 126) ? $tab[$o - 32] : 556;
            } elseif ($c === 0x97) {
                $w += 1000;
            } else {
                $w += 556;
            }
        }
        return $w * $tam / 1000;
    }

    /** Parte um texto em linhas que cabem em $max pontos de largura */
    public function quebrar(string $t, float $max, float $tam, bool $bold = false): array
    {
        $linhas = [];
        $atual = '';
        foreach (preg_split('/\s+/u', trim($t)) as $pal) {
            if ($pal === '') continue;
            $teste = $atual === '' ? $pal : $atual . ' ' . $pal;
            if ($atual === '' || $this->larg($teste, $tam, $bold) <= $max) {
                $atual = $teste;
            } else {
                $linhas[] = $atual;
                $atual = $pal;
            }
        }
        if ($atual !== '') $linhas[] = $atual;
        return $linhas ?: [''];
    }

    /** $alinh: L = $x é o início, R = $x é o fim, C = $x é o centro */
    public function texto(float $x, float $y, string $t, float $tam = 10, bool $bold = false, array $cor = [0, 0, 0], string $alinh = 'L'): void
    {
        if ($alinh === 'R') $x -= $this->larg($t, $tam, $bold);
        elseif ($alinh === 'C') $x -= $this->larg($t, $tam, $bold) / 2;
        $this->emit(sprintf('BT /%s %.2F Tf %s %.2F %.2F Td (%s) Tj ET',
            $bold ? 'F2' : 'F1', $tam, $this->rgb($cor, false), $x, $this->H - $y, $this->esc($this->enc($t))));
    }

    public function linha(float $x1, float $y1, float $x2, float $y2, float $lw = 0.5, array $cor = [0, 0, 0]): void
    {
        $this->emit(sprintf('q %s %.2F w %.2F %.2F m %.2F %.2F l S Q',
            $this->rgb($cor, true), $lw, $x1, $this->H - $y1, $x2, $this->H - $y2));
    }

    public function retangulo(float $x, float $y, float $w, float $h, ?array $fill = null, ?array $traco = null, float $lw = 0.5): void
    {
        $s = 'q ';
        if ($fill) $s .= $this->rgb($fill, false) . ' ';
        if ($traco) $s .= $this->rgb($traco, true) . sprintf(' %.2F w ', $lw);
        $s .= sprintf('%.2F %.2F %.2F %.2F re ', $x, $this->H - $y - $h, $w, $h);
        $s .= ($fill && $traco) ? 'B' : ($fill ? 'f' : 'S');
        $this->emit($s . ' Q');
    }

    /** Desenha um JPEG com largura $w; devolve a altura usada (0 se o ficheiro não for JPEG) */
    public function imagemJpeg(string $ficheiro, float $x, float $y, float $w): float
    {
        $info = @getimagesize($ficheiro);
        if (!$info || $info[2] !== IMAGETYPE_JPEG) return 0.0;
        if (!isset($this->imagens[$ficheiro])) {
            $canais = $info['channels'] ?? 3;
            $this->imagens[$ficheiro] = [
                'nome'  => 'Im' . (count($this->imagens) + 1),
                'dados' => file_get_contents($ficheiro),
                'w'     => $info[0], 'h' => $info[1],
                'cs'    => $canais === 1 ? '/DeviceGray' : ($canais === 4 ? '/DeviceCMYK' : '/DeviceRGB'),
            ];
        }
        $img = $this->imagens[$ficheiro];
        $h = $w * $img['h'] / $img['w'];
        $this->emit(sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /%s Do Q', $w, $h, $x, $this->H - $y - $h, $img['nome']));
        return $h;
    }

    /** Devolve o conteúdo binário do PDF */
    public function saida(): string
    {
        if (!$this->paginas) $this->novaPagina();
        $nImg = count($this->imagens);
        $baseImg = 5;
        $basePag = $baseImg + $nImg;
        $nPag = count($this->paginas);
        $total = $basePag + 2 * $nPag - 1;          // número do último objeto

        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $off = [];
        $obj = function (int $n, string $corpo) use (&$out, &$off) {
            $off[$n] = strlen($out);
            $out .= $n . " 0 obj\n" . $corpo . "\nendobj\n";
        };

        $xobj = '';
        $i = 0;
        foreach ($this->imagens as $img) {
            $xobj .= '/' . $img['nome'] . ' ' . ($baseImg + $i) . ' 0 R ';
            $i++;
        }
        $recursos = '<< /Font << /F1 3 0 R /F2 4 0 R >>' . ($xobj !== '' ? ' /XObject << ' . $xobj . '>>' : '') . ' >>';

        $kids = '';
        for ($p = 0; $p < $nPag; $p++) $kids .= ($basePag + 2 * $p) . ' 0 R ';

        $obj(1, '<< /Type /Catalog /Pages 2 0 R >>');
        $obj(2, '<< /Type /Pages /Kids [' . $kids . '] /Count ' . $nPag . ' >>');
        $obj(3, '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
        $obj(4, '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');

        $i = 0;
        foreach ($this->imagens as $img) {
            $obj($baseImg + $i, sprintf('<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace %s /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>',
                $img['w'], $img['h'], $img['cs'], strlen($img['dados'])) . "\nstream\n" . $img['dados'] . "\nendstream");
            $i++;
        }

        for ($p = 0; $p < $nPag; $p++) {
            $pg = $basePag + 2 * $p;
            $ct = $pg + 1;
            $obj($pg, sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources %s /Contents %d 0 R >>', $this->W, $this->H, $recursos, $ct));
            $obj($ct, '<< /Length ' . strlen($this->paginas[$p]) . " >>\nstream\n" . $this->paginas[$p] . "endstream");
        }

        $xref = strlen($out);
        $out .= "xref\n0 " . ($total + 1) . "\n0000000000 65535 f \n";
        for ($n = 1; $n <= $total; $n++) $out .= sprintf("%010d 00000 n \n", $off[$n]);
        $out .= "trailer\n<< /Size " . ($total + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
        return $out;
    }
}
