<?php
require_once __DIR__ . '/../config.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

const PERFIS = ['armazem' => 'Funcionário do armazém', 'gestor' => 'Gestor de stock', 'admin' => 'Administrador'];

function db(): PDO {
    static $pdo = null;
    if (!$pdo) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
             PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
             PDO::ATTR_EMULATE_PREPARES => false]
        );
    }
    return $pdo;
}

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function redirect(string $p): never { header('Location: ' . BASE_URL . '/' . $p); exit; }
function user(): ?array { return $_SESSION['user'] ?? null; }
function data_pt(string $d): string { return date('d/m/Y H:i', strtotime($d)); }
function eur($v): string { return number_format((float)$v, 2, ',', ' ') . ' €'; }

function csrf_field(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Pedido inválido (CSRF).');
    }
}

function flash(string $msg, string $tipo = 'ok'): void { $_SESSION['flash'] = [$msg, $tipo]; }

function require_login(): void { if (!user()) redirect('login.php'); }
function require_role(array $perfis): void {
    require_login();
    if (!in_array(user()['perfil'], $perfis, true)) {
        flash('Não tens permissão para aceder a essa página.', 'erro');
        redirect('index.php');
    }
}

function pode_gerir_produtos(): bool { return in_array(user()['perfil'] ?? '', ['gestor', 'admin'], true); }

// Situação do stock face ao mínimo: [texto, classe CSS]
function situacao(int $atual, int $min): array {
    if ($atual <= 0)     return ['Esgotado', 'bad'];
    if ($atual <= $min)  return ['Stock baixo', 'warn'];
    return ['OK', 'ok'];
}

// Cria $n zonas seguidas (Z1, Z2, ...) num armazém, continuando a numeração existente
function gerar_zonas(PDO $pdo, int $armazemId, int $n): void {
    $st = $pdo->prepare('SELECT nome FROM zonas WHERE armazem_id = ?');
    $st->execute([$armazemId]);
    $max = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $nome) {
        if (preg_match('/^Z(\d+)$/i', $nome, $m)) $max = max($max, (int)$m[1]);
    }
    $ins = $pdo->prepare('INSERT INTO zonas (armazem_id, nome) VALUES (?, ?)');
    for ($i = 1; $i <= $n; $i++) $ins->execute([$armazemId, 'Z' . ($max + $i)]);
}

// ================= v2 =================
// Email (opcional): copia config_email.exemplo.php para config_email.php e preenche
if (is_file(__DIR__ . '/../config_email.php')) require_once __DIR__ . '/../config_email.php';
if (!defined('MAIL_ATIVO'))     define('MAIL_ATIVO', false);              // true só se o servidor tiver email configurado
if (!defined('MAIL_REMETENTE')) define('MAIL_REMETENTE', 'stocks@localhost');
if (!defined('MODO_DEV'))       define('MODO_DEV', true);                 // mostra links de recuperação no ecrã

const TIPOS_MOV = ['entrada' => 'Entrada', 'saida' => 'Saída', 'transferencia' => 'Transferência', 'ajuste' => 'Ajuste'];
const TAG_MOV   = ['entrada' => 'ok', 'saida' => 'out', 'transferencia' => 'info', 'ajuste' => 'warn'];
const MOTIVOS = [
    'entrada'       => ['Compra a fornecedor', 'Devolução de cliente', 'Stock inicial', 'Outro'],
    'saida'         => ['Venda', 'Avaria / quebra', 'Devolução a fornecedor', 'Consumo interno', 'Outro'],
    'transferencia' => ['Reorganização do armazém', 'Reposição de zona', 'Outro'],
];
const MOTIVOS_AJUSTE = ['Contagem física', 'Quebra / avaria', 'Perda / extravio', 'Erro de registo', 'Outro'];

function auditar(string $acao, string $entidade, ?int $id = null, ?string $detalhes = null): void {
    try {
        $u = user();
        db()->prepare('INSERT INTO auditoria (utilizador_id, utilizador_nome, acao, entidade, entidade_id, detalhes, ip)
                       VALUES (?,?,?,?,?,?,?)')
            ->execute([$u['id'] ?? null, $u['nome'] ?? null, $acao, $entidade, $id,
                       $detalhes !== null ? mb_substr($detalhes, 0, 255) : null, $_SERVER['REMOTE_ADDR'] ?? null]);
    } catch (Throwable $e) { /* a auditoria nunca deve impedir a operação */ }
}

function url_pagina(int $p): string { $q = $_GET; $q['p'] = $p; return '?' . http_build_query($q); }
function paginar(int $total, int $porPagina): array {
    $paginas = max(1, (int)ceil($total / $porPagina));
    $pagina = min(max(1, (int)($_GET['p'] ?? 1)), $paginas);
    return [$pagina, $paginas, ($pagina - 1) * $porPagina];
}
function render_paginacao(int $pagina, int $paginas): string {
    if ($paginas <= 1) return '';
    $h = '<nav class="pag">';
    if ($pagina > 1) $h .= '<a href="' . e(url_pagina($pagina - 1)) . '">‹</a>';
    for ($i = max(1, $pagina - 2); $i <= min($paginas, $pagina + 2); $i++) {
        $h .= $i === $pagina ? '<span class="on">' . $i . '</span>' : '<a href="' . e(url_pagina($i)) . '">' . $i . '</a>';
    }
    if ($pagina < $paginas) $h .= '<a href="' . e(url_pagina($pagina + 1)) . '">›</a>';
    return $h . '</nav>';
}

// $filtro opcional: [zona_id => 'texto a juntar ao nome'] — só mostra essas zonas
function zonas_json(PDO $pdo, ?array $filtro = null): string {
    $z = $pdo->query('SELECT z.id, z.armazem_id, z.nome FROM zonas z JOIN armazens a ON a.id = z.armazem_id
                      WHERE z.ativo = 1 AND a.ativo = 1')->fetchAll();
    if ($filtro !== null) {
        $z = array_values(array_filter($z, fn($r) => isset($filtro[$r['id']])));
        foreach ($z as &$r) $r['nome'] .= ' — ' . $filtro[$r['id']];
        unset($r);
    }
    usort($z, fn($a, $b) => strnatcasecmp($a['nome'], $b['nome']));
    return '<script type="application/json" id="dados-zonas">' .
        json_encode($z, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . '</script>';
}

/** Envio por SMTP (Gmail, Outlook, etc.). Cifra: 'tls' (587, STARTTLS), 'ssl' (465) ou '' (sem cifra). */
function smtp_enviar(string $para, string $assunto, string $corpo, ?string $html = null, array $anexos = [], ?string $thread = null, ?string $respostaPara = null): bool {
    $host = SMTP_HOST; $porta = (int)SMTP_PORTA; $cifra = SMTP_CIFRA;
    $fp = @stream_socket_client(($cifra === 'ssl' ? 'ssl://' : 'tcp://') . "$host:$porta", $en, $es, 15);
    if (!$fp) return false;
    stream_set_timeout($fp, 15);
    $ler = function () use ($fp) { $r = ''; while (($l = fgets($fp, 515)) !== false) { $r .= $l; if (strlen($l) < 4 || $l[3] === ' ') break; } return $r; };
    $cmd = function (string $c, string $ok) use ($fp, $ler) { if ($c !== '') fwrite($fp, $c . "\r\n"); $r = $ler(); return str_starts_with($r, $ok); };
    $dominio = 'voltix.local';
    try {
        if (!$cmd('', '220') || !$cmd("EHLO $dominio", '250')) return false;
        if ($cifra === 'tls') {
            if (!$cmd('STARTTLS', '220') || !@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) return false;
            if (!$cmd("EHLO $dominio", '250')) return false;
        }
        if (SMTP_UTILIZADOR !== '') {
            if (!$cmd('AUTH LOGIN', '334') || !$cmd(base64_encode(SMTP_UTILIZADOR), '334') || !$cmd(base64_encode(SMTP_PASSWORD), '235')) return false;
        }
        $de = MAIL_REMETENTE;
        if (!$cmd("MAIL FROM:<$de>", '250') || !$cmd("RCPT TO:<$para>", '250') || !$cmd('DATA', '354')) return false;
        $cab = 'From: ' . EMPRESA_NOME . " <$de>\r\nTo: <$para>\r\nSubject: =?UTF-8?B?" . base64_encode($assunto) . "?=\r\n"
             . "Date: " . date('r') . "\r\nMIME-Version: 1.0\r\n"
             . 'Message-ID: <' . bin2hex(random_bytes(10)) . '@voltix.local>' . "\r\n";
        if ($respostaPara !== null && filter_var($respostaPara, FILTER_VALIDATE_EMAIL)) $cab .= "Reply-To: <$respostaPara>\r\n";
        if ($thread !== null) {   // agrupa as mensagens da mesma encomenda/produto numa só conversa (como um ticket)
            $raiz = '<' . preg_replace('/[^a-z0-9\-]/i', '', $thread) . '@voltix.local>';
            $cab .= "In-Reply-To: $raiz\r\nReferences: $raiz\r\nX-Voltix-Ticket: " . preg_replace('/[^a-z0-9\-]/i', '', $thread) . "\r\n";
        }
        $b64 = fn(string $t) => chunk_split(base64_encode($t));
        $logo = __DIR__ . '/../assets/img/logo.png';
        if ($html !== null && is_file($logo)) {
            // texto simples + HTML, com o logótipo embebido na própria mensagem
            $b1 = 'rel_' . bin2hex(random_bytes(8)); $b2 = 'alt_' . bin2hex(random_bytes(8));
            $main = "Content-Type: multipart/related; boundary=\"$b1\"\r\n\r\n"
                 . "--$b1\r\nContent-Type: multipart/alternative; boundary=\"$b2\"\r\n\r\n"
                 . "--$b2\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($corpo)
                 . "--$b2\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($html)
                 . "--$b2--\r\n"
                 . "--$b1\r\nContent-Type: image/png; name=\"logo.png\"\r\nContent-Transfer-Encoding: base64\r\nContent-ID: <logo@voltix>\r\nContent-Disposition: inline; filename=\"logo.png\"\r\n\r\n" . $b64(file_get_contents($logo))
                 . "--$b1--\r\n";
        } else {
            $main = "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($corpo);
        }
        if ($anexos) {   // ficheiros em anexo (ex.: PDF da guia de transporte)
            $b3 = 'mix_' . bin2hex(random_bytes(8));
            $msg = $cab . "Content-Type: multipart/mixed; boundary=\"$b3\"\r\n\r\n--$b3\r\n" . $main . "\r\n";
            foreach ($anexos as $a) {
                $nomeA = str_replace(['"', "\r", "\n"], '', $a['nome']);
                $msg .= "--$b3\r\nContent-Type: {$a['mime']}; name=\"$nomeA\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$nomeA\"\r\n\r\n" . $b64($a['dados']);
            }
            $msg .= "--$b3--\r\n";
        } else {
            $msg = $cab . $main;
        }
        // evita que uma linha só com "." termine a mensagem antes do fim
        $msg = preg_replace('/^\./m', '..', $msg);
        fwrite($fp, $msg . "\r\n.\r\n");
        $ok = str_starts_with($ler(), '250');
        $cmd('QUIT', '221');
        return $ok;
    } finally { fclose($fp); }
}
/** Email bonito para um endereço qualquer (ex.: fornecedor). As respostas vão para $respostaPara. */
function avisar_endereco(string $email, string $nome, string $assunto, string $titulo, array $paragrafos, array $detalhes = [], array $anexos = [], ?string $thread = null, ?string $respostaPara = null, ?string $nota = null): bool {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
    $txt = "Exmos. Srs. $nome,\n\n" . implode("\n\n", $paragrafos) . "\n\n";
    foreach ($detalhes as $k => $v) $txt .= "$k: $v\n";
    if ($nota) $txt .= "\n$nota\n";
    $txt .= "\n" . EMPRESA_NOME . "\n" . EMPRESA_MORADA . "\nTel. " . EMPRESA_TELEFONE;
    $html = email_html($titulo, "Exmos. Srs. $nome,", $paragrafos, null, null, $nota, $detalhes);
    return enviar_email($email, $assunto, $txt, $html, $anexos, $thread, $respostaPara);
}

/** «05/12/2026 (sexta-feira)» a partir de uma data Y-m-d; «—» se vazia. */
function data_entrega_pt(?string $d): string {
    if (!$d || !strtotime($d)) return '—';
    $dias = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
    return date('d/m/Y', strtotime($d)) . ' (' . $dias[(int)date('w', strtotime($d))] . ')';
}
function db_tem_coluna(PDO $pdo, string $tabela, string $coluna): bool {
    try { return (bool)$pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '', $tabela) . "` LIKE " . $pdo->quote($coluna))->fetch(); } catch (Throwable $e) { return false; }
}

/** Assunto fixo do «ticket» de uma encomenda: todos os emails dela ficam na mesma conversa. */
function assunto_encomenda(int $encId, string $fornecedor): string {
    return 'Encomenda a fornecedor #' . $encId . ' · ' . $fornecedor;
}

/** Endereço completo de uma página da aplicação (funciona no localhost e através do túnel). */
function url_app(string $rel): string {
    $proxy = !empty($_SERVER['HTTP_X_FORWARDED_PROTO']) || !empty($_SERVER['HTTP_CF_CONNECTING_IP']) || !empty($_SERVER['HTTP_X_FORWARDED_FOR']);
    $proto = $proxy ? (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? 'https') === 'http' ? 'http' : 'https')
                    : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http');
    return $proto . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . BASE_URL . '/' . ltrim($rel, '/');
}

/** Envia um aviso bonito (texto + HTML) a todos os gestores e admins. Devolve true se algum envio correu bem. */
function avisar_gestores(PDO $pdo, string $assunto, string $titulo, string $msg, array $detalhes = [], ?string $ligacao = null, string $botao = 'Abrir na plataforma', ?string $thread = null): bool {
    $ok = false;
    $url = url_app($ligacao ?? 'index.php');
    foreach ($pdo->query("SELECT nome, email FROM utilizadores WHERE ativo = 1 AND perfil IN ('gestor','admin')")->fetchAll() as $d) {
        $txt = "Olá {$d['nome']},\n\n$msg\n\n";
        foreach ($detalhes as $k => $v) $txt .= "$k: $v\n";
        $txt .= "\n$botao: $url\n\n" . EMPRESA_NOME . "\n" . EMPRESA_MORADA . "\nTel. " . EMPRESA_TELEFONE;
        $html = email_html($titulo, "Olá {$d['nome']},", [$msg], $botao, $url, null, $detalhes);
        if (enviar_email($d['email'], $assunto, $txt, $html, [], $thread)) $ok = true;
    }
    return $ok;
}

/** Envia um aviso bonito (texto + HTML) a UM utilizador. Devolve o nome do destinatário se o email saiu, senão null. */
function avisar_utilizador(PDO $pdo, int $uid, string $assunto, string $titulo, string $msg, array $detalhes = [], ?string $ligacao = null, string $botao = 'Abrir na plataforma', array $anexos = [], ?string $thread = null): ?string {
    $q = $pdo->prepare('SELECT nome, email FROM utilizadores WHERE id = ? AND ativo = 1');
    $q->execute([$uid]);
    if (!($d = $q->fetch()) || trim((string)$d['email']) === '') return null;
    $url = url_app($ligacao ?? 'index.php');
    $txt = "Olá {$d['nome']},\n\n$msg\n\n";
    foreach ($detalhes as $k => $v) $txt .= "$k: $v\n";
    $txt .= "\n$botao: $url\n\n" . EMPRESA_NOME . "\n" . EMPRESA_MORADA . "\nTel. " . EMPRESA_TELEFONE;
    $html = email_html($titulo, "Olá {$d['nome']},", [$msg], $botao, $url, null, $detalhes);
    return enviar_email($d['email'], $assunto, $txt, $html, $anexos, $thread) ? $d['nome'] : null;
}

/** Email em HTML com a identidade da empresa (logótipo, botão, morada e contacto). */
function email_html(string $titulo, string $saudacao, array $paragrafos, ?string $botao = null, ?string $url = null, ?string $nota = null, array $detalhes = []): string {
    $h = fn($t) => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
    $corpo = '';
    foreach ($paragrafos as $p) $corpo .= '<p style="margin:0 0 16px;font-size:15px;line-height:1.6;color:#1d2433">' . $h($p) . '</p>';
    $det = '';
    if ($detalhes) {
        $det = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:6px 0 8px;border:1px solid #ece7df;border-radius:10px;border-collapse:separate">';
        foreach ($detalhes as $k => $v) $det .= '<tr><td style="padding:10px 14px;font-size:13px;color:#7a8194;border-bottom:1px solid #f1ede6;width:38%">' . $h((string)$k)
            . '</td><td style="padding:10px 14px;font-size:14px;font-weight:bold;color:#1d2433;border-bottom:1px solid #f1ede6">' . $h((string)$v) . '</td></tr>';
        $det .= '</table>';
    }
    $btn = ($botao && $url) ? '<table role="presentation" cellspacing="0" cellpadding="0" style="margin:26px 0"><tr><td style="background:#ff7005;border-radius:10px">'
        . '<a href="' . $h($url) . '" style="display:inline-block;padding:14px 30px;font-size:15px;font-weight:bold;color:#ffffff;text-decoration:none">' . $h($botao) . '</a></td></tr></table>'
        . '<p style="margin:0 0 6px;font-size:12px;color:#7a8194">Se o botão não funcionar, copia este endereço para o browser:</p>'
        . '<p style="margin:0 0 20px;font-size:12px;word-break:break-all"><a href="' . $h($url) . '" style="color:#0f3470">' . $h($url) . '</a></p>' : '';
    $nt = $nota ? '<div style="margin-top:8px;padding:12px 14px;background:#f6f3ee;border-radius:10px;font-size:13px;color:#555b6d;line-height:1.5">' . $h($nota) . '</div>' : '';
    return '<!DOCTYPE html><html lang="pt"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
        . '<body style="margin:0;padding:0;background:#f6f3ee;font-family:Arial,Helvetica,sans-serif">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f6f3ee;padding:28px 12px"><tr><td align="center">'
        . '<table role="presentation" width="560" cellspacing="0" cellpadding="0" style="max-width:560px;width:100%;background:#ffffff;border-radius:16px;overflow:hidden">'
        . '<tr><td align="center" style="padding:26px 24px 18px;border-bottom:4px solid #ff7005"><img src="cid:logo@voltix" alt="' . $h(EMPRESA_NOME) . '" width="170" style="width:170px;height:auto;display:block;border:0"></td></tr>'
        . '<tr><td style="padding:30px 32px 26px">'
        . '<h1 style="margin:0 0 18px;font-size:22px;color:#021a3f">' . $h($titulo) . '</h1>'
        . '<p style="margin:0 0 16px;font-size:15px;color:#1d2433">' . $h($saudacao) . '</p>' . $corpo . $det . $btn . $nt
        . '<p style="margin:26px 0 0;font-size:15px;color:#1d2433">Com os melhores cumprimentos,<br><strong>A equipa ' . $h(EMPRESA_NOME) . '</strong></p></td></tr>'
        . '<tr><td style="background:#021a3f;padding:20px 32px;font-size:12px;line-height:1.7;color:#c9d3e6">'
        . '<strong style="color:#ffffff;font-size:13px">' . $h(EMPRESA_NOME) . '</strong><br>' . $h(EMPRESA_MORADA) . '<br>Tel. ' . $h(EMPRESA_TELEFONE)
        . '<br><span style="color:#8e9bb5">Mensagem enviada automaticamente pela plataforma de gestão de stock.</span></td></tr>'
        . '</table></td></tr></table></body></html>';
}

function enviar_email(string $para, string $assunto, string $corpo, ?string $html = null, array $anexos = [], ?string $thread = null, ?string $respostaPara = null): bool {
    if (defined('SMTP_HOST') && SMTP_HOST !== '') return smtp_enviar($para, $assunto, $corpo, $html, $anexos, $thread, $respostaPara);
    if (!MAIL_ATIVO) return false;
    $h = 'From: ' . MAIL_REMETENTE . "\r\nContent-Type: text/plain; charset=UTF-8";
    return @mail($para, '=?UTF-8?B?' . base64_encode($assunto) . '?=', $corpo, $h);
}

// ---------- Stock por zona ----------
function validar_local(PDO $pdo, int $aid, int $zid): void {
    $st = $pdo->prepare('SELECT COUNT(*) FROM zonas z JOIN armazens a ON a.id = z.armazem_id
                         WHERE z.id = ? AND z.armazem_id = ? AND z.ativo = 1 AND a.ativo = 1');
    $st->execute([$zid, $aid]);
    if (!$st->fetchColumn()) throw new RuntimeException('Armazém ou zona inválidos.');
}
function stock_zona(PDO $pdo, int $pid, int $zid): int {
    $st = $pdo->prepare('SELECT quantidade FROM stock_local WHERE produto_id = ? AND zona_id = ?');
    $st->execute([$pid, $zid]);
    return (int)$st->fetchColumn();
}
function ajustar_stock_local(PDO $pdo, int $pid, int $aid, int $zid, int $delta): void {
    $pdo->prepare('INSERT INTO stock_local (produto_id, zona_id, armazem_id, quantidade) VALUES (?,?,?,?)
                   ON DUPLICATE KEY UPDATE quantidade = quantidade + VALUES(quantidade)')
        ->execute([$pid, $zid, $aid, $delta]);
}

/**
 * Regista um movimento e atualiza o stock (total e por zona). Chamar DENTRO de uma transação.
 * Chaves: produto_id, tipo, quantidade (ajuste: diferença com sinal), armazem_id, zona_id,
 * armazem_destino_id, zona_destino_id, empresa_id, motivo, observacoes, encomenda_id.
 */
function registar_movimento(PDO $pdo, array $m): array {
    $pid  = (int)$m['produto_id'];
    $tipo = (string)$m['tipo'];
    $qtd  = (int)$m['quantidade'];
    $aid  = (int)($m['armazem_id'] ?? 0);
    $zid  = (int)($m['zona_id'] ?? 0);
    $adid = (int)($m['armazem_destino_id'] ?? 0);
    $zdid = (int)($m['zona_destino_id'] ?? 0);
    $eid  = !empty($m['empresa_id']) ? (int)$m['empresa_id'] : null;

    if (!isset(TIPOS_MOV[$tipo])) throw new RuntimeException('Tipo de movimento inválido.');
    if ($tipo === 'ajuste' ? $qtd === 0 : $qtd <= 0) throw new RuntimeException('Quantidade inválida.');
    if ($aid <= 0 || $zid <= 0) throw new RuntimeException('Escolhe o armazém e a zona.');
    validar_local($pdo, $aid, $zid);

    if ($eid) {
        $c = $pdo->prepare('SELECT COUNT(*) FROM empresas WHERE id = ? AND ativo = 1');
        $c->execute([$eid]);
        if (!$c->fetchColumn()) throw new RuntimeException('Empresa inválida.');
    }
    if ($tipo === 'transferencia') {
        if ($adid <= 0 || $zdid <= 0) throw new RuntimeException('Escolhe o armazém e a zona de destino.');
        validar_local($pdo, $adid, $zdid);
        if ($zid === $zdid) throw new RuntimeException('A zona de destino tem de ser diferente da de origem.');
    } else {
        $adid = $zdid = 0;
    }

    $st = $pdo->prepare('SELECT nome, stock_atual, stock_minimo FROM produtos WHERE id = ? AND ativo = 1 FOR UPDATE');
    $st->execute([$pid]);
    $p = $st->fetch();
    if (!$p) throw new RuntimeException('Produto inválido ou desativado.');
    $antes = (int)$p['stock_atual'];
    $aqui  = stock_zona($pdo, $pid, $zid);
    $delta = 0;

    if ($tipo === 'entrada') {
        ajustar_stock_local($pdo, $pid, $aid, $zid, $qtd);
        $delta = $qtd;
    } elseif ($tipo === 'saida') {
        if ($qtd > $aqui) throw new RuntimeException("Stock insuficiente nesta zona (disponível: $aqui).");
        ajustar_stock_local($pdo, $pid, $aid, $zid, -$qtd);
        $delta = -$qtd;
    } elseif ($tipo === 'transferencia') {
        if ($qtd > $aqui) throw new RuntimeException("Stock insuficiente na zona de origem (disponível: $aqui).");
        ajustar_stock_local($pdo, $pid, $aid, $zid, -$qtd);
        ajustar_stock_local($pdo, $pid, $adid, $zdid, $qtd);
    } else { // ajuste
        if ($aqui + $qtd < 0) throw new RuntimeException("O ajuste deixaria a zona com stock negativo (atual: $aqui).");
        ajustar_stock_local($pdo, $pid, $aid, $zid, $qtd);
        $delta = $qtd;
    }
    if ($delta !== 0) {
        $pdo->prepare('UPDATE produtos SET stock_atual = stock_atual + ? WHERE id = ?')->execute([$delta, $pid]);
    }
    // A coluna encomenda_cliente_id só existe depois de correr sql/migracao_encomendas_clientes.sql
    static $temColCli = null;
    if ($temColCli === null) {
        $temColCli = (bool)$pdo->query("SHOW COLUMNS FROM movimentos LIKE 'encomenda_cliente_id'")->fetch();
    }
    $cols = 'produto_id, utilizador_id, armazem_id, zona_id, empresa_id, tipo, quantidade, armazem_destino_id, zona_destino_id, motivo, observacoes, encomenda_id';
    $vals = [$pid, user()['id'], $aid, $zid, $eid, $tipo, $qtd, $adid ?: null, $zdid ?: null,
             ($m['motivo'] ?? '') !== '' ? $m['motivo'] : null,
             ($m['observacoes'] ?? '') !== '' ? $m['observacoes'] : null,
             !empty($m['encomenda_id']) ? (int)$m['encomenda_id'] : null];
    if ($temColCli) { $cols .= ', encomenda_cliente_id'; $vals[] = !empty($m['encomenda_cliente_id']) ? (int)$m['encomenda_cliente_id'] : null; }
    $pdo->prepare("INSERT INTO movimentos ($cols) VALUES (" . implode(',', array_fill(0, count($vals), '?')) . ')')->execute($vals);
    return ['id' => (int)$pdo->lastInsertId(), 'produto_id' => $pid, 'nome' => $p['nome'], 'antes' => $antes,
            'depois' => $antes + $delta, 'minimo' => (int)$p['stock_minimo']];
}

// Depois do commit: cria aviso (e email, se configurado) quando o stock passa para o mínimo ou abaixo
function avisar_stock_baixo(PDO $pdo, array $info): void {
    if (!($info['antes'] > $info['minimo'] && $info['depois'] <= $info['minimo'])) return;
    try {
        $msg = sprintf('%s desceu para %d un. (mínimo %d).', $info['nome'], $info['depois'], $info['minimo']);
        $enviado = avisar_gestores($pdo, 'Alerta de stock: ' . $info['nome'], 'Alerta de stock baixo',
            'Um produto chegou ao stock mínimo e pode ser preciso reabastecer.',
            ['Produto' => $info['nome'], 'Stock atual' => $info['depois'] . ' un.', 'Stock mínimo' => $info['minimo'] . ' un.'],
            'produto_stock.php?id=' . (int)$info['produto_id'], 'Ver produto', 'stock-' . (int)$info['produto_id']) ? 1 : 0;
        $pdo->prepare('INSERT INTO avisos (produto_id, mensagem, email_enviado) VALUES (?,?,?)')
            ->execute([$info['produto_id'], $msg, $enviado]);
    } catch (Throwable $e) { }
}

// Nota do armazém para o gestor/admin (aparece no Dashboard e vai por email, se configurado)
function nota_armazem(PDO $pdo, int $produtoId, string $assunto, string $msg, ?string $ligacao = null, array $detalhes = [], ?array $ticket = null): void {
    try {
        $enviado = avisar_gestores($pdo, $ticket['assunto'] ?? $assunto, $assunto, $msg, $detalhes, $ligacao, $ligacao ? 'Abrir encomenda' : 'Abrir na plataforma', $ticket['ref'] ?? null) ? 1 : 0;
        $pdo->prepare('INSERT INTO avisos (produto_id, mensagem, email_enviado) VALUES (?,?,?)')->execute([$produtoId, mb_substr($msg, 0, 255), $enviado]);
    } catch (Throwable $e) { }
}

// ---------- Uploads ----------
function guardar_upload(string $campo, string $pasta, array $mimes, int $maxBytes): ?string {
    if (empty($_FILES[$campo]) || $_FILES[$campo]['error'] === UPLOAD_ERR_NO_FILE) return null;
    $f = $_FILES[$campo];
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Falha no envio do ficheiro.');
    if ($f['size'] > $maxBytes) throw new RuntimeException('Ficheiro demasiado grande (máx. ' . round($maxBytes / 1048576) . ' MB).');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($mimes[$mime])) throw new RuntimeException('Tipo de ficheiro não permitido.');
    $dir = __DIR__ . '/../uploads/' . $pasta;
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $nome = bin2hex(random_bytes(10)) . '.' . $mimes[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $nome)) {
        throw new RuntimeException('Não foi possível guardar o ficheiro (verifica as permissões da pasta uploads).');
    }
    return $nome;
}
function apagar_upload(?string $pasta, ?string $nome): void {
    if ($pasta && $nome && preg_match('/^[a-f0-9]+\.[a-z]+$/', $nome)) @unlink(__DIR__ . '/../uploads/' . $pasta . '/' . $nome);
}

// ---------- Código de barras Code 39 (SVG, sem bibliotecas) ----------
function code39_svg(string $texto, int $altura = 60): string {
    static $t = [
        '0'=>'nnnwwnwnn','1'=>'wnnwnnnnw','2'=>'nnwwnnnnw','3'=>'wnwwnnnnn','4'=>'nnnwwnnnw','5'=>'wnnwwnnnn',
        '6'=>'nnwwwnnnn','7'=>'nnnwnnwnw','8'=>'wnnwnnwnn','9'=>'nnwwnnwnn','A'=>'wnnnnwnnw','B'=>'nnwnnwnnw',
        'C'=>'wnwnnwnnn','D'=>'nnnnwwnnw','E'=>'wnnnwwnnn','F'=>'nnwnwwnnn','G'=>'nnnnnwwnw','H'=>'wnnnnwwnn',
        'I'=>'nnwnnwwnn','J'=>'nnnnwwwnn','K'=>'wnnnnnnww','L'=>'nnwnnnnww','M'=>'wnwnnnnwn','N'=>'nnnnwnnww',
        'O'=>'wnnnwnnwn','P'=>'nnwnwnnwn','Q'=>'nnnnnnwww','R'=>'wnnnnnwwn','S'=>'nnwnnnwwn','T'=>'nnnnwnwwn',
        'U'=>'wwnnnnnnw','V'=>'nwwnnnnnw','W'=>'wwwnnnnnn','X'=>'nwnnwnnnw','Y'=>'wwnnwnnnn','Z'=>'nwwnwnnnn',
        '-'=>'nwnnnnwnw','.'=>'wwnnnnwnn',' '=>'nwwnnnwnn','*'=>'nwnnwnwnn',
    ];
    $texto = '*' . strtoupper(preg_replace('/[^0-9A-Za-z\-\. ]/', '', $texto)) . '*';
    $n = 2; $w = 5; $x = 10; $barras = '';
    foreach (str_split($texto) as $ch) {
        $pad = $t[$ch] ?? null;
        if (!$pad) continue;
        for ($i = 0; $i < 9; $i++) {
            $l = $pad[$i] === 'w' ? $w : $n;
            if ($i % 2 === 0) $barras .= '<rect x="' . $x . '" y="0" width="' . $l . '" height="' . $altura . '"/>';
            $x += $l;
        }
        $x += $n;
    }
    $largura = $x + 10 - $n;
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $largura . ' ' . $altura . '" width="' . $largura . '" height="' . $altura . '" fill="#000">' . $barras . '</svg>';
}

// Produtos a repor (stock <= mínimo), com a quantidade já encomendada e a quantidade sugerida
function sugestoes_reposicao(PDO $pdo, ?int $fornecedorId = null): array {
    $sql = "SELECT p.id, p.referencia, p.nome, p.stock_atual, p.stock_minimo, p.preco_compra, p.fornecedor_id, f.nome AS fornecedor,
                   COALESCE((SELECT SUM(l.quantidade) FROM encomenda_linhas l JOIN encomendas e ON e.id = l.encomenda_id
                             WHERE l.produto_id = p.id AND e.estado IN ('rascunho','enviada')), 0) AS pendente
            FROM produtos p LEFT JOIN empresas f ON f.id = p.fornecedor_id
            WHERE p.ativo = 1 AND p.stock_atual <= p.stock_minimo";
    $par = [];
    if ($fornecedorId !== null) { $sql .= ' AND p.fornecedor_id = ?'; $par[] = $fornecedorId; }
    $st = $pdo->prepare($sql . ' ORDER BY f.nome, p.nome');
    $st->execute($par);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $alvo = max($r['stock_minimo'] * 2, $r['stock_minimo'] + 1);
        $r['sugerido'] = max(0, $alvo - $r['stock_atual'] - $r['pendente']);
        if ($r['sugerido'] > 0) $out[] = $r;
    }
    return $out;
}
const ESTADOS_ENC = ['rascunho' => 'Rascunho', 'enviada' => 'Enviada', 'recebida' => 'Recebida', 'cancelada' => 'Cancelada'];
const TAG_ENC = ['rascunho' => 'info', 'enviada' => 'warn', 'recebida' => 'ok', 'cancelada' => 'bad'];
const ESTADOS_ENC_CLI = ['rascunho' => 'Rascunho', 'expedida' => 'Expedida', 'entregue' => 'Entregue', 'cancelada' => 'Cancelada'];
const TAG_ENC_CLI = ['rascunho' => 'info', 'expedida' => 'warn', 'entregue' => 'ok', 'cancelada' => 'bad'];

// ---------- Dados da empresa (Voltix) ----------
// Para mudar, define estas constantes no config.php (antes de serem usadas aqui).
if (!defined('EMPRESA_NOME'))     define('EMPRESA_NOME', 'Voltix');
if (!defined('EMPRESA_MORADA'))   define('EMPRESA_MORADA', 'Rua Dr. António Bernardino de Almeida, 431, 4249-015 Porto');
if (!defined('EMPRESA_TELEFONE')) define('EMPRESA_TELEFONE', '+351 228 340 500');

// Prefixo da referência = primeiras 3 letras da empresa fornecedora (sem acentos), ex.: Efapel -> EFA
function prefixo_fornecedor(?string $nome): string {
    $palavra = preg_split('/[\s\-]+/', trim((string)$nome))[0] ?? '';
    $palavra = strtr($palavra, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ü'=>'u','ç'=>'c',
        'Á'=>'A','À'=>'A','Â'=>'A','Ã'=>'A','É'=>'E','Ê'=>'E','Í'=>'I','Ó'=>'O','Ô'=>'O','Õ'=>'O','Ú'=>'U','Ç'=>'C']);
    $p = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $palavra), 0, 3));
    return $p !== '' ? $p : 'GEN';
}

// Próxima referência automática: PREFIXO-NNN (PREFIXO = inicial do fornecedor; GEN se não tiver fornecedor)
function proxima_referencia(PDO $pdo, ?int $fornecedorId = null): string {
    $nome = null;
    if ($fornecedorId) {
        $st = $pdo->prepare('SELECT nome FROM empresas WHERE id = ?');
        $st->execute([$fornecedorId]);
        $nome = $st->fetchColumn() ?: null;
    }
    $pre = prefixo_fornecedor($nome);
    $st = $pdo->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING(referencia, " . (strlen($pre) + 2) . ") AS UNSIGNED)), 0) FROM produtos WHERE referencia REGEXP ?");
    $st->execute(['^' . $pre . '-[0-9]+$']);
    return sprintf('%s-%03d', $pre, (int)$st->fetchColumn() + 1);
}

/**
 * Avisa por email que uma encomenda foi cancelada. Chamar DEPOIS de gravar o cancelamento.
 * $tipo: 'fornecedor' ou 'cliente'; $estadoAntes: estado da encomenda antes de ser cancelada.
 * Devolve uma frase para a mensagem flash (vazia se não houve envios).
 */
function email_cancelamento_encomenda(PDO $pdo, string $tipo, int $id, string $estadoAntes): string {
    try {
        $cli = $tipo === 'cliente';
        $tab = $cli ? 'encomendas_clientes' : 'encomendas';
        $linhasTab = $cli ? 'encomenda_cliente_linhas' : 'encomenda_linhas';
        $st = $pdo->prepare("SELECT e.*, f.nome AS emp_nome, f.email AS emp_email FROM $tab e JOIN empresas f ON f.id = e.empresa_id WHERE e.id = ?");
        $st->execute([$id]);
        $enc = $st->fetch();
        if (!$enc) return '';
        $ls = $pdo->prepare("SELECT p.nome, l.quantidade FROM $linhasTab l JOIN produtos p ON p.id = l.produto_id WHERE l.encomenda_id = ? ORDER BY l.id");
        $ls->execute([$id]);
        $prods = array_map(fn($r) => $r['nome'] . ' × ' . $r['quantidade'], $ls->fetchAll());
        $q = $pdo->prepare('SELECT nome, email, perfil FROM utilizadores WHERE id = ?');
        $q->execute([user()['id']]);
        $eu = $q->fetch() ?: ['nome' => user()['nome'], 'email' => '', 'perfil' => user()['perfil']];
        $quem = $eu['nome'] . ' (' . PERFIS[$eu['perfil']] . ')';
        $quando = date('d/m/Y H:i');

        $det = [($cli ? 'Encomenda de cliente' : 'Encomenda') => '#' . $id, ($cli ? 'Cliente' : 'Fornecedor') => $enc['emp_nome'],
                'Produtos' => implode(', ', $prods) ?: '—', 'Estado anterior' => ucfirst($estadoAntes),
                'Cancelada por' => $quem, 'Data do cancelamento' => $quando];
        $assunto = $cli ? 'Encomenda de cliente #' . $id . ' · ' . $enc['emp_nome'] : assunto_encomenda($id, $enc['emp_nome']);
        $thread = ($cli ? 'enccli-' : 'enc-') . $id;
        $ligacao = ($cli ? 'encomenda_cliente_ver.php?id=' : 'encomenda_ver.php?id=') . $id;
        $enviados = [];

        // 1) A empresa (só se já tinha sido avisada: fornecedor com encomenda enviada, cliente com encomenda expedida)
        $jaAvisada = $cli ? $estadoAntes === 'expedida' : $estadoAntes === 'enviada';
        if ($jaAvisada && trim((string)$enc['emp_email']) !== '') {
            $para = $cli
                ? ['A encomenda n.º ' . $id . ' foi cancelada pela ' . EMPRESA_NOME . '.', 'Pedimos desculpa pelo incómodo. Se já recebeu mercadoria desta encomenda, ou se tiver alguma dúvida, basta responder a este email.']
                : ['A ' . EMPRESA_NOME . ' cancelou o pedido de encomenda n.º ' . $id . ', enviado anteriormente.', 'Pedimos que não prepare nem expeça esta encomenda. Para qualquer esclarecimento, basta responder a este email.'];
            $detEmp = [($cli ? 'Encomenda' : 'Pedido de encomenda') => '#' . $id, 'Produtos' => implode(', ', $prods) ?: '—', 'Data do cancelamento' => $quando];
            $subj = $cli ? $assunto : 'Pedido de encomenda #' . $id . ' · ' . EMPRESA_NOME;
            if (avisar_endereco($enc['emp_email'], $enc['emp_nome'], $subj, $cli ? 'Encomenda cancelada' : 'Pedido de encomenda cancelado', $para, $detEmp,
                    [], $thread . ($cli ? '-cliente' : '-fornecedor'), $eu['email'] ?: null)) $enviados[] = $enc['emp_nome'];
        }

        // 2) Equipa: quem fez o pedido no armazém e quem criou a encomenda (menos quem cancelou)
        $uids = [];
        foreach (['pedido_por', 'criado_por'] as $c) {
            if (!empty($enc[$c]) && (int)$enc[$c] !== (int)user()['id']) $uids[(int)$enc[$c]] = true;
        }
        foreach (array_keys($uids) as $uid) {
            $nome = avisar_utilizador($pdo, $uid, $assunto, 'Encomenda cancelada',
                'A encomenda #' . $id . ' (' . $enc['emp_nome'] . ') foi cancelada por ' . $eu['nome'] . '.' . ($cli && $estadoAntes === 'expedida' ? ' O stock já foi devolvido às zonas de origem.' : ''),
                $det, $ligacao, 'Ver encomenda', [], $thread);
            if ($nome) $enviados[] = $nome;
        }
        return $enviados ? ' Foi enviado email de cancelamento a ' . implode(', ', $enviados) . '.' : '';
    } catch (Throwable $e) {
        return '';
    }
}

/** gera o PDF da guia de transporte de uma encomenda de cliente e devolve o conteúdo (ou null se não der) */
function guia_cliente_bytes(int $encId): ?string {
    $GLOBALS['GUIA_RETORNAR'] = true; $GLOBALS['GUIA_BIN'] = null;
    $antes = $_GET['id'] ?? null; $_GET['id'] = $encId;
    try { (function () { require __DIR__ . '/../guia_transporte_cliente.php'; })(); }
    catch (Throwable $e) { $GLOBALS['GUIA_BIN'] = null; }
    finally { if ($antes === null) unset($_GET['id']); else $_GET['id'] = $antes; $GLOBALS['GUIA_RETORNAR'] = false; }
    return $GLOBALS['GUIA_BIN'];
}

/**
 * Quando se cria uma encomenda de cliente, manda email à empresa com os produtos,
 * a nota de encomenda e a guia de transporte. Devolve um texto para juntar à mensagem do ecrã.
 */
function email_encomenda_cliente(PDO $pdo, int $id): string {
    try {
        require_once __DIR__ . '/nota_encomenda.php';
        $q = $pdo->prepare('SELECT e.data_entrega, c.nome, c.email FROM encomendas_clientes e JOIN empresas c ON c.id = e.empresa_id WHERE e.id = ?');
        $q->execute([$id]);
        $enc = $q->fetch();
        if (!$enc) return '';
        if (trim((string)$enc['email']) === '') return ' O cliente não tem email registado, por isso não foi enviado o email.';

        $ls = $pdo->prepare('SELECT p.referencia, p.nome, l.quantidade, l.preco_venda FROM encomenda_cliente_linhas l JOIN produtos p ON p.id = l.produto_id WHERE l.encomenda_id = ? ORDER BY l.id');
        $ls->execute([$id]);
        $iva = (float)IVA_TAXA; $det = []; $sem = 0.0; $com = 0.0;
        foreach ($ls->fetchAll() as $l) {
            $det[$l['referencia'] . ' · ' . $l['nome']] = $l['quantidade'] . ' un. × ' . eur($l['preco_venda']);
            $linhaSem = round($l['quantidade'] * $l['preco_venda'], 2);
            $sem += $linhaSem; $com += round($linhaSem * (1 + $iva / 100), 2);
        }
        $det['Total sem IVA'] = eur($sem);
        $det['Total com IVA (' . rtrim(rtrim(number_format($iva, 2, ',', ''), '0'), ',') . '%)'] = eur($com);
        if (!empty($enc['data_entrega'])) $det['Entrega prevista'] = data_entrega_pt($enc['data_entrega']);

        // contacto de quem registou a encomenda (as respostas do cliente vão para ele)
        $u = $pdo->prepare('SELECT nome, email' . (db_tem_coluna($pdo, 'utilizadores', 'telefone') ? ', telefone' : ', NULL AS telefone')
            . (db_tem_coluna($pdo, 'utilizadores', 'extensao') ? ', extensao' : ', NULL AS extensao') . ' FROM utilizadores WHERE id = ?');
        $u->execute([user()['id']]);
        $eu = $u->fetch() ?: ['nome' => user()['nome'], 'email' => '', 'telefone' => null, 'extensao' => null];
        $det['Contacto'] = $eu['nome'] . ($eu['email'] ? ' · ' . $eu['email'] : '') . ($eu['telefone'] ? ' · Tel. ' . $eu['telefone'] : '') . ($eu['extensao'] ? ' · ext. ' . $eu['extensao'] : '');

        $anexos = nota_encomenda_anexo($pdo, 'cliente', $id);
        if ($guia = guia_cliente_bytes($id)) {
            $anexos[] = ['nome' => 'guia_transporte_' . str_pad((string)$id, 4, '0', STR_PAD_LEFT) . '.pdf', 'mime' => 'application/pdf', 'dados' => $guia];
        }
        $ok = avisar_endereco($enc['email'], $enc['nome'], 'Encomenda n.º ' . $id . ' · ' . EMPRESA_NOME, 'Encomenda registada',
            ['Obrigado pela sua encomenda. Registámos a encomenda n.º ' . $id . ', com o detalhe abaixo.',
             count($anexos) > 1 ? 'Seguem em anexo a nota de encomenda e a guia de transporte.' : 'Segue em anexo a nota de encomenda.'],
            $det, $anexos, 'enccli-' . $id, $eu['email'] ?: null,
            'Para qualquer esclarecimento basta responder a este email: a resposta segue para ' . $eu['nome'] . '.');
        return $ok ? ' Enviámos o email ao cliente (' . $enc['email'] . ') com a nota de encomenda e a guia de transporte.' : ' Não foi possível enviar o email ao cliente.';
    } catch (Throwable $e) {
        return ' Não foi possível enviar o email ao cliente.';
    }
}

