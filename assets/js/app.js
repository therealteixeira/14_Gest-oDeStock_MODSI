document.addEventListener('DOMContentLoaded', () => {
  const $ = id => document.getElementById(id);


  // Modo escuro: o botão guarda a escolha no browser (localStorage)
  const aplicarTema = escuro => {
    if (escuro) document.documentElement.setAttribute('data-tema', 'escuro');
    else document.documentElement.removeAttribute('data-tema');
    document.querySelectorAll('[data-tema-toggle]').forEach(b => b.textContent = escuro ? '☀️ Modo claro' : '🌙 Modo escuro');
  };
  aplicarTema(document.documentElement.getAttribute('data-tema') === 'escuro');
  document.querySelectorAll('[data-tema-toggle]').forEach(b => {
    b.addEventListener('click', () => {
      const escuro = document.documentElement.getAttribute('data-tema') !== 'escuro';
      aplicarTema(escuro);
      try { localStorage.setItem('tema', escuro ? 'escuro' : 'claro'); } catch (e) { }
    });
  });

  // Mostrar/ocultar password
  document.querySelectorAll('[data-toggle-pass]').forEach(btn => {
    btn.addEventListener('click', () => {
      const i = $(btn.dataset.togglePass);
      i.type = i.type === 'password' ? 'text' : 'password';
      btn.textContent = i.type === 'password' ? 'Mostrar' : 'Ocultar';
    });
  });

  // Confirmações (formulários e botões)
  document.querySelectorAll('form[data-confirm]').forEach(f => {
    f.addEventListener('submit', e => { if (!confirm(f.dataset.confirm)) e.preventDefault(); });
  });
  document.querySelectorAll('[data-confirm-btn]').forEach(b => {
    b.addEventListener('click', e => { if (!confirm(b.dataset.confirmBtn)) e.preventDefault(); });
  });

  // Filtro instantâneo (página de empresas)
  const filtro = $('filtro');
  if (filtro) {
    const linhas = document.querySelectorAll('#tabela tbody tr');
    filtro.addEventListener('input', () => {
      const q = filtro.value.toLowerCase();
      linhas.forEach(l => l.style.display = l.textContent.toLowerCase().includes(q) ? '' : 'none');
    });
  }

  // Zonas dependentes do armazém (select[data-zona-de="id-do-armazem"])
  const dz = $('dados-zonas');
  if (dz) {
    const zonas = JSON.parse(dz.textContent);
    document.querySelectorAll('select[data-zona-de]').forEach(sz => {
      const sa = $(sz.dataset.zonaDe);
      if (!sa) return;
      const preencher = manter => {
        const a = sa.value;
        sz.innerHTML = '';
        sz.add(new Option(a ? '— escolher zona —' : '— escolhe primeiro o armazém —', ''));
        zonas.filter(z => String(z.armazem_id) === a).forEach(z => sz.add(new Option(z.nome, z.id)));
        if (manter) sz.value = manter;
        sz.dispatchEvent(new Event('change'));
      };
      sa.addEventListener('change', () => preencher(''));
      preencher(sz.dataset.selected && sz.dataset.selected !== '0' ? sz.dataset.selected : '');
    });
  }

  // Margem no formulário de produto
  const pc = $('preco_compra'), pv = $('preco_unit'), mg = $('margem');
  if (pc && pv && mg) {
    const calc = () => {
      const c = parseFloat(pc.value.replace(',', '.')) || 0, v = parseFloat(pv.value.replace(',', '.')) || 0;
      mg.value = v > 0 ? (((v - c) / v) * 100).toFixed(0) + ' %  (' + (v - c).toFixed(2) + ' €/un.)' : '—';
    };
    pc.addEventListener('input', calc); pv.addEventListener('input', calc); calc();
  }

  // Encomendas: linhas dinâmicas
  const linhasEnc = $('linhas');
  if (linhasEnc) {
    const modelo = linhasEnc.querySelector('.linha');
    $('add-linha').addEventListener('click', () => {
      const c = modelo.cloneNode(true);
      c.querySelectorAll('input').forEach(i => i.value = '');
      c.querySelector('select').value = '';
      linhasEnc.appendChild(c);
    });
    linhasEnc.addEventListener('click', e => {
      if (!e.target.classList.contains('rem-linha')) return;
      const row = e.target.closest('.linha');
      if (linhasEnc.querySelectorAll('.linha').length > 1) row.remove();
      else { row.querySelectorAll('input').forEach(i => i.value = ''); row.querySelector('select').value = ''; }
    });
    linhasEnc.addEventListener('change', e => {
      if (!e.target.classList.contains('sel-prod')) return;
      const o = e.target.selectedOptions[0], row = e.target.closest('.linha');
      const pr = row.querySelector('[name="preco[]"]'), q = row.querySelector('[name="quantidade[]"]');
      if (o && o.dataset.preco && (!pr.value || parseFloat(pr.value) === 0)) pr.value = o.dataset.preco;
      if (!q.value) q.value = 1;
    });
  }

  // Movimentos
  const dm = $('dados-mov');
  if (dm) {
    const D = JSON.parse(dm.textContent);
    const selP = $('produto_id'), selT = $('tipo'), selE = $('empresa_id'), selM = $('motivo');
    const selZ = $('zona_id'), selZD = $('zona_destino_id'), selAD = $('armazem_destino_id');
    const info = $('stock-info');

    const anotar = sel => {
      const pid = selP.value;
      [...sel.options].forEach(o => {
        if (!o.value) return;
        if (!o.dataset.base) o.dataset.base = o.text;
        const q = ((D.stock[pid] || {})[o.value]) || 0;
        o.text = pid ? `${o.dataset.base} (${q} un.)` : o.dataset.base;
      });
    };
    const selEnc = $('encomenda_id');
    D.encomendas.forEach(e => selEnc.add(new Option('#' + e.id + ' · ' + e.fornecedor, e.id)));
    const qtdIn = document.querySelector('[name="quantidade"]');
    const atualizar = () => {
      const t = selT.value, trans = t === 'transferencia';
      const entForn = t === 'entrada_fornecedor', pedForn = t === 'pedido_fornecedor';
      const mov = !entForn && !pedForn;                    // entrada, saída, transferência
      $('bloco-produto').hidden = entForn;
      selP.required = !entForn; qtdIn.required = !entForn;
      $('bloco-local').hidden = !mov;
      $('armazem_id').required = mov; selZ.required = mov;
      $('bloco-destino').hidden = !trans;
      $('bloco-empresa').hidden = trans || entForn;
      $('bloco-encomenda').hidden = !entForn;
      selEnc.required = entForn;
      if (!entForn) selEnc.value = '';
      selE.required = pedForn;
      selAD.required = trans; selZD.required = trans;
      $('lbl-origem').textContent = trans ? 'Armazém de origem' : 'Armazém';
      $('empresa-label').textContent = t === 'saida' ? 'Cliente' : 'Fornecedor';
      const mM = selM.value; selM.innerHTML = '';
      selM.add(new Option('— opcional —', ''));
      (D.motivos[t] || []).forEach(m => selM.add(new Option(m, m)));
      selM.value = mM;
      const mE = selE.value; selE.innerHTML = '';
      selE.add(new Option(pedForn ? '— escolher fornecedor —' : '— sem empresa —', ''));
      D.empresas.filter(e => e.tipo === 'ambos' || e.tipo === (t === 'saida' ? 'cliente' : 'fornecedor'))
        .forEach(e => selE.add(new Option(e.nome, e.id)));
      selE.value = mE;
    };
    if (D.meuArmazem && !$('armazem_id').value) { $('armazem_id').value = D.meuArmazem; $('armazem_id').dispatchEvent(new Event('change')); }
    selT.addEventListener('change', atualizar); atualizar();

    [selZ, selZD].forEach(s => s.addEventListener('change', () => anotar(s)));
    selP.addEventListener('change', () => {
      anotar(selZ); anotar(selZD);
      const o = selP.options[selP.selectedIndex];
      info.textContent = o && o.dataset.stock !== undefined ? 'Stock total: ' + o.dataset.stock + ' un.' : '';
    });

    // Escolher o produto pela referência (escrever e Enter, ou escolher na lista de sugestões)
    const scan = $('scan');
    const porReferencia = avisar => {
      const v = scan.value.trim().toUpperCase();
      if (!v) return false;
      const p = D.produtos.find(x => x.ref === v);
      if (p) { selP.value = p.id; selP.dispatchEvent(new Event('change')); return true; }
      if (avisar) { scan.setCustomValidity('Referência não encontrada.'); scan.reportValidity(); scan.setCustomValidity(''); }
      return false;
    };
    scan.addEventListener('input', () => porReferencia(false));      // seleciona logo que a referência está completa
    scan.addEventListener('keydown', e => {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      if (porReferencia(true)) document.querySelector('[name="quantidade"]').focus();
    });
    selP.addEventListener('change', () => {                           // escolher no menu preenche a referência
      const p = D.produtos.find(x => String(x.id) === selP.value);
      scan.value = p ? p.ref : '';
    });
    if (D.pre) { selP.value = D.pre; selP.dispatchEvent(new Event('change')); }
  }

  // Mensagens desaparecem sozinhas
  document.querySelectorAll('.flash.ok').forEach(f => setTimeout(() => f.classList.add('hide'), 7000));
});
