<?php
require __DIR__ . '/config.php';
require __DIR__ . '/config_email.php';
function lerResp($fp) { $r = ''; while (($l = fgets($fp, 515)) !== false) { $r .= $l; if (strlen($l) < 4 || $l[3] === ' ') break; } return trim($r); }
function passo($fp, $cmd, $mostrar) { if ($cmd !== '') fwrite($fp, $cmd . "\r\n"); $r = lerResp($fp); echo "  > " . $mostrar . "\n    < " . str_replace("\n", "\n      ", $r) . "\n"; return $r; }
echo "Servidor: " . SMTP_HOST . ":" . SMTP_PORTA . "  cifra=" . SMTP_CIFRA . "  utilizador=" . SMTP_UTILIZADOR . "  MAIL_ATIVO=" . (MAIL_ATIVO ? 'sim' : 'NÃO') . "\n";
$fp = @stream_socket_client((SMTP_CIFRA === 'ssl' ? 'ssl://' : 'tcp://') . SMTP_HOST . ':' . SMTP_PORTA, $en, $es, 10);
if (!$fp) { echo "FALHOU a ligação ($en) $es\n=> a porta está bloqueada (rede/VPN/firewall) ou o servidor não responde.\n"; exit(1); }
stream_set_timeout($fp, 10);
echo "  < " . lerResp($fp) . "\n";
passo($fp, 'EHLO localhost', 'EHLO');
if (SMTP_CIFRA === 'tls') {
    $r = passo($fp, 'STARTTLS', 'STARTTLS');
    if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) { echo "FALHOU a cifra TLS\n"; exit(1); }
    passo($fp, 'EHLO localhost', 'EHLO (já cifrado)');
}
passo($fp, 'AUTH LOGIN', 'AUTH LOGIN');
passo($fp, base64_encode(SMTP_UTILIZADOR), '(utilizador)');
$r = passo($fp, base64_encode(SMTP_PASSWORD), '(password)');
echo str_starts_with($r, '235') ? "\nOK: autenticação aceite. O servidor está bem.\n" : "\nFALHOU a autenticação => password de aplicação errada, revogada ou conta bloqueada pelo Google.\n";
passo($fp, 'QUIT', 'QUIT');
