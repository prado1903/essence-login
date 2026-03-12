<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../helpers.php';

auth_require();

$pageTitle = 'Movimentos Financeiros';
$activeKey = 'fin_mov';
require_once __DIR__ . '/../partials/layout.php';
$csrf = csrf_token();

ob_start();
?>
<style>
  .grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
  @media(max-width:1000px){.grid{grid-template-columns:1fr}}
  .row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
  .right{justify-content:flex-end}
  .hint{color:#64748b;font-weight:800}
  .simple-table{width:100%;border-collapse:collapse}
  .simple-table th{padding:8px;background:#f8fafc;border-bottom:1px solid #e2e8f0;text-align:left;font-weight:900;color:#475569}
  .simple-table td{padding:8px;border-bottom:1px solid #eef2f7;font-weight:800;color:#0f172a}
  .simple-table tr:hover td{background:#f8fafc}
</style>

<section class="card">
  <form id="formMov">
    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

    <div class="grid">
      <div>
        <label class="label">Data</label>
        <input class="input" type="date" name="dataMovimento" id="dataMovimento" required>
      </div>

      <div>
        <label class="label">Tipo</label>
        <select class="input" name="tipo" id="tipo" required>
          <option value="ENTRADA">Entrada</option>
          <option value="SAIDA">Saída</option>
          <option value="TRANSFERENCIA">Transferência</option>
          <option value="TAXA">Taxa</option>
        </select>
      </div>

      <div>
        <label class="label">Conta (origem)</label>
        <select class="input" name="idContaFinanceira" id="idContaFinanceira" required></select>
      </div>

      <div id="boxContaDestino" style="display:none;">
        <label class="label">Conta (destino)</label>
        <select class="input" name="idContaDestino" id="idContaDestino"></select>
      </div>

      <div>
        <label class="label">Valor</label>
        <input class="input" type="number" step="0.01" min="0" name="valor" id="valor" required>
      </div>

      <div>
        <label class="label">Categoria (Plano de contas)</label>
        <select class="input" name="idPlanoConta" id="idPlanoConta">
          <option value="">(Sem categoria)</option>
        </select>
      </div>

      <div class="full" style="grid-column:1/-1;">
        <label class="label">Descrição</label>
        <input class="input" type="text" name="descricao" id="descricao" maxlength="200" placeholder="Ex.: Recebimento, Pagamento, Transferência..." required>
        <div class="hint" style="margin-top:6px;">
          Dica: use “Taxa” para tarifas bancárias e “Transferência” para movimentar entre contas.
        </div>
      </div>
    </div>

    <div class="row right" style="margin-top:12px;">
      <button type="submit" class="btn btn-primary">Lançar movimento</button>
    </div>
  </form>
</section>

<section class="card">
  <div class="row" style="justify-content:space-between;margin-bottom:10px;">
    <h3 style="margin:0;">Movimentos</h3>
    <div class="row">
      <input class="input" type="date" id="fIni" style="width:170px">
      <input class="input" type="date" id="fFim" style="width:170px">
      <button type="button" class="btn btn-secondary" id="btnFiltrar">Filtrar</button>
    </div>
  </div>

  <div id="tblMov"></div>
</section>

<script>
(function(){
  const csrf = <?= json_encode($csrf) ?>;

  const form = document.getElementById('formMov');
  const tipo = document.getElementById('tipo');
  const boxContaDestino = document.getElementById('boxContaDestino');
  const idContaFinanceira = document.getElementById('idContaFinanceira');
  const idContaDestino = document.getElementById('idContaDestino');
  const idPlanoConta = document.getElementById('idPlanoConta');
  const tbl = document.getElementById('tblMov');
  const fIni = document.getElementById('fIni');
  const fFim = document.getElementById('fFim');
  const btnFiltrar = document.getElementById('btnFiltrar');

  function todayYmd(){
    const d = new Date();
    const y = d.getFullYear();
    const m = String(d.getMonth()+1).padStart(2,'0');
    const day = String(d.getDate()).padStart(2,'0');
    return y+'-'+m+'-'+day;
  }

  document.getElementById('dataMovimento').value = todayYmd();

  function fmtBr(ymd){
    if (!ymd) return '';
    const m = String(ymd).match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (!m) return String(ymd);
    return m[3]+'/'+m[2]+'/'+m[1];
  }
  function fmtMoney(v){
    const n = Number(v||0);
    return n.toLocaleString('pt-BR',{minimumFractionDigits:2, maximumFractionDigits:2});
  }
  function esc(s){
    return String(s||'').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;');
  }

  function updateTipoUI(){
    const t = tipo.value;
    boxContaDestino.style.display = (t === 'TRANSFERENCIA') ? '' : 'none';
    if (t !== 'TRANSFERENCIA') idContaDestino.value = '';
  }
  tipo.addEventListener('change', updateTipoUI);
  updateTipoUI();

  async function loadCombos(){
    // contas
    const rc = await fetch('api_financeiro.php?action=list_contas');
    const jc = await rc.json();
    idContaFinanceira.innerHTML = '';
    idContaDestino.innerHTML = '';
    (jc.rows||[]).forEach(r=>{
      const o1 = document.createElement('option');
      o1.value = r.id;
      o1.textContent = r.nome + ' ('+r.tipo+')';
      idContaFinanceira.appendChild(o1);

      const o2 = document.createElement('option');
      o2.value = r.id;
      o2.textContent = r.nome + ' ('+r.tipo+')';
      idContaDestino.appendChild(o2);
    });

    // plano contas
    const rp = await fetch('api_financeiro.php?action=list_plano');
    const jp = await rp.json();
    idPlanoConta.innerHTML = '<option value="">(Sem categoria)</option>';
    (jp.rows||[]).forEach(r=>{
      const o = document.createElement('option');
      o.value = r.id;
      o.textContent = r.tipo + ' • ' + r.grupo + ' / ' + r.subgrupo;
      idPlanoConta.appendChild(o);
    });
  }

  async function loadTable(){
    const params = new URLSearchParams();
    params.set('action','list_mov');
    if (fIni.value) params.set('ini', fIni.value);
    if (fFim.value) params.set('fim', fFim.value);

    const r = await fetch('api_financeiro.php?'+params.toString());
    const j = await r.json();

    const rows = j.rows || [];
    let html = '<table class="simple-table"><thead><tr>'+
      '<th>Data</th><th>Tipo</th><th>Conta</th><th>Descrição</th><th style="width:140px;">Valor</th><th style="width:90px;"></th>'+
    '</tr></thead><tbody>';

    if (!rows.length){
      html += '<tr><td colspan="6" style="color:#64748b;">Nenhum movimento.</td></tr>';
    } else {
      rows.forEach(r=>{
        const v = (r.tipo==='SAIDA' || r.tipo==='TAXA') ? -Number(r.valor) : Number(r.valor);
        html += '<tr>'+
          '<td>'+fmtBr(r.dataMovimento)+'</td>'+
          '<td>'+esc(r.tipo)+'</td>'+
          '<td>'+esc(r.contaNome)+'</td>'+
          '<td title="'+esc(r.descricao)+'">'+esc(r.descricao)+'</td>'+
          '<td style="text-align:right;">'+fmtMoney(v)+'</td>'+
          '<td style="text-align:right;"><button type="button" class="btn btn-danger btn-mini" data-del="'+r.id+'">Excluir</button></td>'+
        '</tr>';
      });
    }

    html += '</tbody></table>';
    tbl.innerHTML = html;
  }

  form.addEventListener('submit', async (e)=>{
    e.preventDefault();

    const fd = new FormData(form);
    fd.append('action','save_mov');

    const r = await fetch('api_financeiro.php', { method:'POST', body: fd });
    const j = await r.json();

    if (!j.success){
      alert(j.message || 'Falha ao lançar movimento.');
      return;
    }

    form.reset();
    document.getElementById('dataMovimento').value = todayYmd();
    updateTipoUI();
    await loadTable();
  });

  btnFiltrar.addEventListener('click', loadTable);

  document.body.addEventListener('click', async (e)=>{
    const btn = e.target.closest('[data-del]');
    if (!btn) return;
    if (!confirm('Excluir este movimento?')) return;

    const fd = new FormData();
    fd.append('csrf_token', csrf);
    fd.append('action','delete_mov');
    fd.append('id', btn.getAttribute('data-del'));

    const r = await fetch('api_financeiro.php', { method:'POST', body: fd });
    const j = await r.json();
    if (!j.success){
      alert(j.message || 'Falha ao excluir.');
      return;
    }
    await loadTable();
  });

  // defaults filtro mês atual
  const now = new Date();
  const y = now.getFullYear();
  const m = String(now.getMonth()+1).padStart(2,'0');
  fIni.value = y+'-'+m+'-01';
  fFim.value = y+'-'+m+'-'+String(new Date(y, now.getMonth()+1, 0).getDate()).padStart(2,'0');

  (async ()=>{
    await loadCombos();
    await loadTable();
  })();
})();
</script>

<?php
$contentHtml = ob_get_clean();
require __DIR__ . '/../partials/layout.php';