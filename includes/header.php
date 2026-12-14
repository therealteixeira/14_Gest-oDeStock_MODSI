<?php
$sess = user();
$paginaAtual = basename($_SERVER['SCRIPT_NAME']);
// As variáveis do menu ficam dentro desta função para não colidirem com as das páginas ($q, $f, $u, ...)
$__menu = (function (array $sess): array {
$todos = ['armazem', 'gestor', 'admin'];
$msgNovas = 0;
try { $qq = db()->prepare('SELECT COUNT(*) FROM mensagens WHERE para_id = ? AND lida = 0'); $qq->execute([$sess['id']]); $msgNovas = (int)$qq->fetchColumn(); } catch (Throwable $ee) { }
$ger = ['gestor', 'admin'];
// Secções do menu lateral: título => itens [ficheiro, texto, ícone, perfis]
$seccoes = [
    'Geral' => [
        ['index.php',              'Dashboard',          '◧', $todos],
        ['contactos.php',          'Contactos e chat',   '☏', $todos],
    ],
    'Stock' => [
        ['catalogo.php',           'Produtos',           '◎', $todos],
        ['produtos.php',           'Inventário',         '▦', $todos],
        ['movimentos.php',         'Movimentos',         '⇄', $todos],
        ['contagem.php',           'Contagens',          '✓', $ger],
    ],
    'Encomendas' => [
        ['encomendas.php',         'A fornecedor',       '✉', $todos],
        ['encomendas_clientes.php','De clientes',        '✆', $todos],
    ],
    'Estrutura' => [
        ['armazens.php',           'Armazéns e zonas',   '▤', $todos],
        ['empresas.php',           'Empresas',           '⌂', $todos],
    ],
    'Administração' => [
        ['utilizadores.php',       'Utilizadores',       '☺', ['admin']],
        ['auditoria.php',          'Auditoria',          '☰', ['admin']],
    ],
];

    return [$seccoes, $msgNovas];
})($sess);
[$__seccoes, $__msgNovas] = $__menu;
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo ?? 'Página') ?> · <?= e(EMPRESA_NOME) ?></title>
<link rel="icon" href="<?= BASE_URL ?>/assets/img/favicon.png">
<script>try{if(localStorage.getItem('tema')==='escuro')document.documentElement.setAttribute('data-tema','escuro')}catch(e){}</script>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<script src="<?= BASE_URL ?>/assets/js/app.js?v=<?= @filemtime(__DIR__ . '/../assets/js/app.js') ?>" defer></script>
</head>
<body>
<div class="app">
  <aside class="sidebar">
    <a class="brand-logo" href="<?= BASE_URL ?>/index.php">
      <img src="<?= BASE_URL ?>/assets/img/logo.png" alt="<?= e(EMPRESA_NOME) ?>" width="190" height="66" style="width:190px;max-width:100%;height:auto">
    </a>
    <nav>
      <?php foreach ($__seccoes as $__nomeSec => $__itens):
          $__vis = array_filter($__itens, fn($__i) => in_array($sess['perfil'], $__i[3], true));
          if (!$__vis) continue; ?>
        <div class="nav-sec"><?= e($__nomeSec) ?></div>
        <?php foreach ($__vis as [$__f, $__label, $__ico]): ?>
          <a href="<?= BASE_URL . '/' . $__f ?>" class="<?= $paginaAtual === $__f ? 'on' : '' ?>" <?= $__f === 'contactos.php' ? 'id="nav-contactos"' : '' ?>><i><?= $__ico ?></i><?= e($__label) ?><?php if ($__f === 'contactos.php'): ?> <span class="badge" id="nav-badge" <?= $__msgNovas > 0 ? '' : 'hidden' ?>><?= (int)$__msgNovas ?></span><?php endif; ?></a>
        <?php endforeach; ?>
      <?php endforeach; unset($__nomeSec, $__itens, $__vis, $__f, $__label, $__ico); ?>
    </nav>
    <div class="me">
      <strong><?= e($sess['nome']) ?></strong>
      <small><?= e(PERFIS[$sess['perfil']]) ?></small>
      <button type="button" class="tema-btn" data-tema-toggle>🌙 Modo escuro</button>
      <a href="<?= BASE_URL ?>/perfil.php">A minha conta</a>
      <a href="<?= BASE_URL ?>/logout.php">Terminar sessão</a>
    </div>
  </aside>
  <main class="content">
    <?php if (!empty($_SESSION['flash'])): [$fmsg, $ftipo] = $_SESSION['flash']; unset($_SESSION['flash']); ?>
      <div class="flash <?= $ftipo === 'erro' ? 'erro' : 'ok' ?>"><?= e($fmsg) ?></div>
    <?php endif; ?>
    <h1><?= e($titulo ?? '') ?></h1>
    <script>
    // Alerta de mensagens novas em qualquer página (clicar abre a conversa em Contactos)
    (() => {
      const base = <?= json_encode(BASE_URL) ?>;
      const naContactos = <?= json_encode($paginaAtual === 'contactos.php') ?>;
      let visto = +(sessionStorage.getItem('chat_visto') || 0);
      const badge = document.getElementById('nav-badge');
      const toast = (m) => {
        document.querySelectorAll('.toast-msg').forEach(t => t.remove());
        const a = document.createElement('a'); a.className = 'toast-msg';
        a.href = base + '/contactos.php?com=' + m.de_id;
        const t = document.createElement('strong'); t.textContent = '💬 ' + m.nome; a.appendChild(t);
        const p = document.createElement('span'); p.textContent = m.texto.length > 90 ? m.texto.slice(0, 90) + '…' : m.texto; a.appendChild(p);
        document.body.appendChild(a); setTimeout(() => a.classList.add('on'), 20);
        setTimeout(() => a.remove(), 15000);
      };
      const verificar = async () => {
        if (document.hidden) return;
        try {
          const r = await fetch(base + '/chat_api.php?acao=resumo', { credentials: 'same-origin' });
          if (!r.ok) return; const j = await r.json();
          if (badge) { badge.hidden = !j.total; badge.textContent = j.total; }
          if (j.ultimo && j.ultimo.id > visto) {
            if (!naContactos) toast(j.ultimo);
            visto = j.ultimo.id; sessionStorage.setItem('chat_visto', visto);
          }
        } catch (e) { }
      };
      verificar(); setInterval(verificar, 6000);
    })();
    </script>
