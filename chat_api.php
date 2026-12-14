<?php
// API do chat interno (JSON). Só para utilizadores com sessão.
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$pdo = db();
$eu = (int)user()['id'];

function saida(array $d, int $http = 200): never { http_response_code($http); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

if (!$pdo->query("SHOW TABLES LIKE 'mensagens'")->fetch()) saida(['erro' => 'Falta correr sql/migracao_chat.sql'], 503);

$acao = $_GET['acao'] ?? $_POST['acao'] ?? '';

if ($acao === 'enviar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $para = (int)($_POST['para'] ?? 0);              // 0 = Geral
    $texto = trim($_POST['texto'] ?? '');
    if ($texto === '' || mb_strlen($texto) > 1000) saida(['erro' => 'Mensagem vazia ou com mais de 1000 caracteres.'], 422);
    if ($para) {
        $c = $pdo->prepare('SELECT COUNT(*) FROM utilizadores WHERE id = ? AND ativo = 1 AND id <> ?');
        $c->execute([$para, $eu]);
        if (!$c->fetchColumn()) saida(['erro' => 'Destinatário inválido.'], 422);
    }
    $pdo->prepare('INSERT INTO mensagens (de_id, para_id, texto) VALUES (?,?,?)')->execute([$eu, $para ?: null, $texto]);
    saida(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
}

if ($acao === 'resumo') {
    $t = $pdo->prepare('SELECT COUNT(*) FROM mensagens WHERE para_id = ? AND lida = 0');
    $t->execute([$eu]);
    $u = $pdo->prepare('SELECT m.id, m.de_id, u.nome, m.texto FROM mensagens m JOIN utilizadores u ON u.id = m.de_id
                        WHERE m.para_id = ? AND m.lida = 0 ORDER BY m.id DESC LIMIT 1');
    $u->execute([$eu]);
    $ult = $u->fetch() ?: null;
    if ($ult) { $ult['id'] = (int)$ult['id']; $ult['de_id'] = (int)$ult['de_id']; }
    saida(['total' => (int)$t->fetchColumn(), 'ultimo' => $ult]);
}

if ($acao === 'listar') {
    $com = (int)($_GET['com'] ?? 0);                 // 0 = Geral
    $apos = max(0, (int)($_GET['apos'] ?? 0));
    if ($com) {
        $st = $pdo->prepare('SELECT m.id, m.de_id, m.texto, m.criado_em FROM mensagens m
                             WHERE m.id > ? AND ((m.de_id = ? AND m.para_id = ?) OR (m.de_id = ? AND m.para_id = ?))
                             ORDER BY m.id DESC LIMIT 200');
        $st->execute([$apos, $eu, $com, $com, $eu]);
        $pdo->prepare('UPDATE mensagens SET lida = 1 WHERE de_id = ? AND para_id = ? AND lida = 0')->execute([$com, $eu]);
    } else {
        $st = $pdo->prepare('SELECT m.id, m.de_id, m.texto, m.criado_em FROM mensagens m WHERE m.id > ? AND m.para_id IS NULL ORDER BY m.id DESC LIMIT 200');
        $st->execute([$apos]);
    }
    $msgs = array_reverse($st->fetchAll());
    foreach ($msgs as &$m) { $m['id'] = (int)$m['id']; $m['de_id'] = (int)$m['de_id']; $m['hora'] = date('H:i d/m', strtotime($m['criado_em'])); unset($m['criado_em']); }
    unset($m);
    $nl = $pdo->prepare('SELECT de_id, COUNT(*) FROM mensagens WHERE para_id = ? AND lida = 0 GROUP BY de_id');
    $nl->execute([$eu]);
    $naoLidas = [];
    foreach ($nl->fetchAll(PDO::FETCH_NUM) as [$d, $n]) $naoLidas[(int)$d] = (int)$n;
    $ul = $pdo->prepare('SELECT CASE WHEN de_id = ? THEN para_id ELSE de_id END AS outro, MAX(id) FROM mensagens
                         WHERE para_id IS NOT NULL AND (de_id = ? OR para_id = ?) GROUP BY outro');
    $ul->execute([$eu, $eu, $eu]);
    $ultimas = [];
    foreach ($ul->fetchAll(PDO::FETCH_NUM) as [$o, $i]) $ultimas[(int)$o] = (int)$i;
    saida(['mensagens' => $msgs, 'nao_lidas' => (object)$naoLidas, 'ultimas' => (object)$ultimas]);
}

saida(['erro' => 'Ação inválida.'], 400);
