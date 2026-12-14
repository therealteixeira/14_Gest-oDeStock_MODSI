<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
$pdo = db();
$eu = (int)user()['id'];
$temChat = (bool)$pdo->query("SHOW TABLES LIKE 'mensagens'")->fetch();
$temTel = (bool)$pdo->query("SHOW COLUMNS FROM utilizadores LIKE 'telefone'")->fetch();
$temArm = (bool)$pdo->query("SHOW COLUMNS FROM utilizadores LIKE 'armazem_id'")->fetch();

$temExt = (bool)$pdo->query("SHOW COLUMNS FROM utilizadores LIKE 'extensao'")->fetch();
$temFixo = $temArm && (bool)$pdo->query("SHOW COLUMNS FROM armazens LIKE 'telefone'")->fetch();
$sql = 'SELECT u.id, u.nome, u.email, u.perfil, ' . ($temTel ? 'u.telefone' : 'NULL AS telefone') . ', ' . ($temExt ? 'u.extensao' : 'NULL AS extensao') . ', ' . ($temFixo ? 'a.telefone AS fixo' : 'NULL AS fixo') . ', ' . ($temArm ? 'a.nome AS armazem' : 'NULL AS armazem')
     . ' FROM utilizadores u ' . ($temArm ? 'LEFT JOIN armazens a ON a.id = u.armazem_id ' : '') . 'WHERE u.ativo = 1 ORDER BY u.nome';
$pessoas = $pdo->query($sql)->fetchAll();
// Número de contacto: fixo do armazém (ou da empresa) + extensão
function contacto_fixo(array $p): string {
    $n = $p['fixo'] ?: ($p['armazem'] ? '' : EMPRESA_TELEFONE);
    if ($n === '') return '—';
    return $n . ($p['extensao'] ? ' · ext. ' . $p['extensao'] : '');
}
$naoLidas = []; $ultimas = [];
if ($temChat) {
    $q = $pdo->prepare('SELECT CASE WHEN de_id = ? THEN para_id ELSE de_id END AS outro, MAX(id) FROM mensagens WHERE para_id IS NOT NULL AND (de_id = ? OR para_id = ?) GROUP BY outro');
    $q->execute([$eu, $eu, $eu]);
    foreach ($q->fetchAll(PDO::FETCH_NUM) as [$o, $i]) $ultimas[(int)$o] = (int)$i;
    $q = $pdo->prepare('SELECT de_id, COUNT(*) FROM mensagens WHERE para_id = ? AND lida = 0 GROUP BY de_id');
    $q->execute([$eu]);
    foreach ($q->fetchAll(PDO::FETCH_NUM) as [$d, $n]) $naoLidas[(int)$d] = (int)$n;
}
$dados = ['eu' => $eu, 'csrf' => $_SESSION['csrf'] ?? (csrf_field() ? $_SESSION['csrf'] : ''),
    'ultimas' => (object)$ultimas, 'naoLidas' => (object)$naoLidas, 'pessoas' => array_map(fn($p) => ['id' => (int)$p['id'], 'nome' => $p['nome']], $pessoas), 'base' => BASE_URL];

$titulo = 'Contactos';
include __DIR__ . '/includes/header.php';
?>
<?php if (!$temChat): ?><div class="flash erro">Falta ativar o chat. Executa: <code>sudo mysql stocks &lt; sql/migracao_chat.sql</code></div><?php endif; ?>
<div class="chat-grid">
  <aside class="card chat-lista" id="chat-lista">
    <button type="button" class="chat-item on" data-id="0">
      <span class="av">#</span><span class="ci"><strong>Geral</strong><small class="muted">Todos os colaboradores</small></span>
    </button>
    <?php foreach ($pessoas as $p): if ((int)$p['id'] === $eu) continue; ?>
      <button type="button" class="chat-item" data-id="<?= (int)$p['id'] ?>">
        <span class="av"><?= e(mb_strtoupper(mb_substr($p['nome'], 0, 1))) ?></span>
        <span class="ci">
          <strong><?= e($p['nome']) ?></strong>
          <small class="muted"><?= e(PERFIS[$p['perfil']]) ?><?= $p['armazem'] ? ' · ' . e($p['armazem']) : '' ?></small>
          <small class="muted">☎ <?= e(contacto_fixo($p)) ?></small>
          <small class="muted"><?= $p['telefone'] ? '📱 ' . e($p['telefone']) . ' · ' : '' ?>✉ <?= e($p['email']) ?></small>
        </span>
        <span class="badge" <?= empty($naoLidas[$p['id']]) ? 'hidden' : '' ?>><?= (int)($naoLidas[$p['id']] ?? 0) ?></span>
      </button>
    <?php endforeach; ?>
  </aside>
  <section class="card chat-painel">
    <header class="chat-topo"><strong id="chat-titulo">Geral</strong><small class="muted" id="chat-sub">Mensagens visíveis para todos</small></header>
    <div class="chat-msgs" id="chat-msgs" aria-live="polite"></div>
    <form id="chat-form" class="chat-form" autocomplete="off">
      <input id="chat-texto" maxlength="1000" placeholder="Escreve uma mensagem…" <?= $temChat ? '' : 'disabled' ?>>
      <button class="btn" <?= $temChat ? '' : 'disabled' ?>>Enviar</button>
    </form>
  </section>
</div>

<section class="card table-wrap">
  <h3>Diretório</h3>
  <table>
    <thead><tr><th>Nome</th><th>Função</th><th>Armazém</th><th>Telefone fixo</th><th>Extensão</th><th>Telemóvel</th><th>Email</th></tr></thead>
    <tbody>
    <?php foreach ($pessoas as $p): ?>
      <tr><td><strong><?= e($p['nome']) ?></strong><?= (int)$p['id'] === $eu ? ' <span class="tag info">tu</span>' : '' ?></td>
          <td><?= e(PERFIS[$p['perfil']]) ?></td><td><?= e($p['armazem'] ?? '—') ?></td>
          <?php $fx = $p['fixo'] ?: ($p['armazem'] ? '' : EMPRESA_TELEFONE); ?>
          <td><?= $fx ? '<a href="tel:' . e(preg_replace('/[^+\d]/', '', (str_starts_with($fx, '+') ? $fx : '+351' . $fx))) . '">' . e($fx) . '</a>' : '—' ?></td>
          <td><?= $p['extensao'] ? e($p['extensao']) : '—' ?></td>
          <td><?= $p['telefone'] ? '<a href="tel:' . e(preg_replace('/[^+\d]/', '', $p['telefone'])) . '">' . e($p['telefone']) . '</a>' : '—' ?></td>
          <td><a href="mailto:<?= e($p['email']) ?>"><?= e($p['email']) ?></a></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p class="muted">O fixo é o do armazém onde cada pessoa trabalha; a extensão distingue os colegas. O telemóvel (opcional) preenche-se em «A minha conta».</p>
</section>

<script type="application/json" id="chat-dados"><?= json_encode($dados, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<script>
(() => {
  const D = JSON.parse(document.getElementById('chat-dados').textContent);
  const nomes = {}; D.pessoas.forEach(p => nomes[p.id] = p.nome);
  const $ = id => document.getElementById(id);
  const msgs = $('chat-msgs'), form = $('chat-form'), texto = $('chat-texto');
  let com = 0, ultimo = 0, timer = null;
  let ultimas = D.ultimas || {}, naoLidas = D.naoLidas || {};
  const lista = $('chat-lista');
  // Conversas com mensagens por ler sobem para o topo; depois a Geral e as restantes pela última mensagem
  const ordenar = () => {
    const itens = [...lista.querySelectorAll('.chat-item')];
    const chave = b => { const id = +b.dataset.id;
      if (id && (naoLidas[id] || 0) > 0 && id !== com) return [3, ultimas[id] || 0];
      if (!id) return [2, 0];
      return [1, ultimas[id] || 0]; };
    itens.sort((a, b) => { const x = chave(a), y = chave(b); return (y[0] - x[0]) || (y[1] - x[1]) || a.textContent.localeCompare(b.textContent); });
    itens.forEach(b => lista.appendChild(b));
  };

  const url = a => D.base + '/chat_api.php?acao=' + a;
  const juntar = lista => {
    const fundo = msgs.scrollHeight - msgs.scrollTop - msgs.clientHeight < 60;
    lista.forEach(m => {
      const meu = m.de_id === D.eu;
      const d = document.createElement('div'); d.className = 'msg ' + (meu ? 'meu' : 'outro');
      if (!meu && com === 0) { const a = document.createElement('small'); a.className = 'autor'; a.textContent = nomes[m.de_id] || 'Utilizador'; d.appendChild(a); }
      const t = document.createElement('div'); t.className = 'txt'; t.textContent = m.texto; d.appendChild(t);
      const h = document.createElement('small'); h.className = 'hora muted'; h.textContent = m.hora; d.appendChild(h);
      msgs.appendChild(d); ultimo = Math.max(ultimo, m.id);
    });
    if (lista.length && fundo) msgs.scrollTop = msgs.scrollHeight;
  };
  const badges = nl => document.querySelectorAll('.chat-item[data-id]').forEach(b => {
    const id = +b.dataset.id; if (!id) return;
    const n = nl[id] || 0, el = b.querySelector('.badge');
    if (id === com) { el.hidden = true; return; }
    el.hidden = !n; el.textContent = n;
  });
  const carregar = async (reset) => {
    try {
      const r = await fetch(url('listar') + '&com=' + com + '&apos=' + (reset ? 0 : ultimo), { credentials: 'same-origin' });
      if (!r.ok) return; const j = await r.json();
      if (reset) { msgs.innerHTML = ''; ultimo = 0; }
      juntar(j.mensagens); naoLidas = j.nao_lidas || {}; ultimas = j.ultimas || ultimas; badges(naoLidas); ordenar();
      if (reset) msgs.scrollTop = msgs.scrollHeight;
    } catch (e) { }
  };
  const escolher = id => {
    com = id;
    document.querySelectorAll('.chat-item').forEach(b => b.classList.toggle('on', +b.dataset.id === id));
    $('chat-titulo').textContent = id ? nomes[id] : 'Geral';
    $('chat-sub').textContent = id ? 'Conversa privada' : 'Mensagens visíveis para todos';
    carregar(true); texto.focus();
  };
  document.querySelectorAll('.chat-item').forEach(b => b.addEventListener('click', () => escolher(+b.dataset.id)));
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const v = texto.value.trim(); if (!v) return;
    const fd = new FormData(); fd.append('acao', 'enviar'); fd.append('csrf', D.csrf); fd.append('para', com); fd.append('texto', v);
    texto.value = '';
    try { const r = await fetch(url('enviar'), { method: 'POST', body: fd, credentials: 'same-origin' });
      if (!r.ok) { const j = await r.json().catch(() => ({})); texto.value = v; alert(j.erro || 'Não foi possível enviar.'); return; }
      await carregar(false); msgs.scrollTop = msgs.scrollHeight;
    } catch (err) { texto.value = v; }
  });
  ordenar();
  const pre = +(new URLSearchParams(location.search).get('com') || 0);
  if (pre && nomes[pre] && pre !== D.eu) escolher(pre); else carregar(true);
  timer = setInterval(() => { if (!document.hidden) carregar(false); }, 4000);
})();
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
