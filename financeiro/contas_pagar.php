<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../partials/layout.php';
auth_require();

$pageTitle = 'Contas a Pagar';
$activeKey = 'fin_pagar';
$csrf = csrf_token();

ob_start();
?>
<style>
  .grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
  @media(max-width:1000px){.grid{grid-template-columns:1fr}}
  .row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
  .right{justify-content:flex-end}
  .simple-table{width:100%;border-collapse:collapse}
  .simple-table th{padding:8px;background:#f8fafc;border-bottom:1px solid #e2e8f0;text-align:left;font-weight:900;color:#475569}
  .simple-table td{padding:8px;border-bottom:1px solid #eef2f7;font-weight:800;color:#0f172a}
  .simple-table tr:hover td{background:#f8fafc}
  .pill{display:inline-block;padding:2px 8px;border-radius:999px;font-weight:900;font-size:.8rem;border:1px solid transparent}
  .pill.aberto{background:#fff7ed;border-color:#fed7aa;color:#7c2d12}
  .pill.parcial{background:#eff6ff;border-color:#bfdbfe;color:#1e40af}
  .pill.pago{background:#ecfdf5;border-color:#86efac;color:#065f46}
</style>

<section class="card">
  <form id="formCP">
    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

    <div class="grid">
      <div>
        <label class="label">Categoria (Plano de contas)</label>
        <select class="input" name="idPlanoConta" id="idPlanoConta" required></select>
      </div>

      <div>
        <label class="label">Descrição</label>
        <input class="input" type="text" name="descricao" id="descricao" maxlength="160" required placeholder="Ex.: Aluguel, Internet, Material...">
      </div>

      <div>
        <label class="label">Data emissão</label>
        <input class="input" type="date" name="dataEmissao" id="dataEmissao" required>
      </div>

      <div>
        <label class="label">Vencimento</label>
        <input class="input" type="date" name="dataVencimento" id="dataVencimento" required>
      </div>

      <div>
        <label class="label">Valor</label>
        <input class="input" type="number" step="0.01" min="0" name="valorOriginal" id="valorOriginal" required>
      </div>
    </div>

    <div class="row right" style="margin-top:12px;">
      <button type="submit" class="btn btn-primary">Lançar conta a pagar</button>
    </div>
  </form>
</section>

<section class="card">
  <div class="row" style="justify-content:space-between;margin-bottom:10px;">
    <h3 style="margin:0;">Títulos</h3>
    <div class="row">
      <select class="input" id="fStatus" style="width:160px">
        <option value="">Todos</option>
        <option value="ABERTO">Abertos</option>
        <option value="PARCIAL">Parciais</option>
        <option value="PAGO">Pagos</option>
      </select>
      <button type="button" class="btn btn-secondary" id="btnFiltrar">Filtrar</button>
    </div>
  </div>

  <div id="tblCP"></div>
</section>

<div class="modal-backdrop" id="modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title" id="modalTitle">Pagamento</h3>
      <button type="button" class="btn btn-secondary" id="modalClose" aria-label="Fechar modal">Fechar</button>
    </div>
    <div class="modal-body" id="modalBody"></div>
    <div class="modal-actions" id="modalActions"></div>
  </div>
</div>

<script>
(function(){
  const csrf = <?= json_encode($csrf) ?>;

  const form = document.getElementById('formCP');
  const idPlanoConta = document.getElementById('idPlanoConta');
  const tbl = document.getElementById('tblCP');
  const fStatus = document.getElementById('fStatus');
  const btnFiltrar = document.getElementById('btnFiltrar');

  // modal simples
  const modal = document.getElementById('modal');
  const modalTitle = document.getElementById('modalTitle');
  const modalBody = document.getElementById('modalBody');
  const modalActions = document.getElementById('modalActions');
  const modalClose = document.getElementById('modalClose');
  let lastFocus = null;

  function openModal(title, bodyHtml, actions){
    lastFocus = document.activeElement;
    modalTitle.textContent = title;
    modalBody.innerHTML = bodyHtml || '';
    modalActions.innerHTML = '';
    (actions||[]).forEach((a, idx)=>{
      const b = document.createElement('button');
      b.type = 'button';
      b.className = a.className || 'btn btn-secondary';
      b.textContent = a.text || 'OK';
      b.addEventListener('click', ()=>a.onClick && a.onClick());
      modalActions.appendChild(b);
      if (idx===0) setTimeout(()=>b.focus(), 0);
    });
    modal.classList.add('open');
  }
  function closeModal(){
    modal.classList.remove('open');
    if (lastFocus && lastFocus.focus) setTimeout(()=>lastFocus.focus(), 0);
  }
  modalClose.addEventListener('click', closeModal);
  modal.addEventListener('click', (e)=>{ if (e.target===modal) closeModal(); });
  document.addEventListener('keydown', (e)=>{ if (e.key==='Escape' && modal.classList.contains('open')) closeModal(); });

  function todayYmd(){
    const d = new Date();
    return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');
  }
  function fmtBr(ymd){
    if (!ymd) return '';
    const m = String(ymd).match(/^(\d{4})-(\d{2})-(\d{2})$/);
    return m ? (m[3]+'/'+m[2]+'/'+m[1]) : String(ymd);
  }
  function money(v){
    return Number(v||0).toLocaleString('pt-BR',{minimumFractionDigits:2, maximumFractionDigits:2});
  }
  function esc(s){
    return String(s||'').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;');
  }

  document.getElementById('dataEmissao').value = todayYmd();
  document.getElementById('dataVencimento').value = todayYmd();

  async function loadPlano(){
    const r = await fetch('api_financeiro.php?action=list_plano');
    const j = await r.json();
    idPlanoConta.innerHTML = '';
    (j.rows||[])
      .filter(x=>x.tipo==='DESPESA')
      .forEach(r=>{
        const o = document.createElement('option');
        o.value = r.id;
        o.textContent = r.grupo + ' / ' + r.subgrupo;
        idPlanoConta.appendChild(o);
      });
  }

  async function loadTable(){
    const params = new URLSearchParams();
    params.set('action','list_cp');
    if (fStatus.value) params.set('status', fStatus.value);

    const r = await fetch('api_financeiro_pagar.php?'+params.toString());
    const j = await r.json();
    const rows = j.rows || [];

    let html = '<table class="simple-table"><thead><tr>'+
      '<th>Emissão</th><th>Venc.</th><th>Descrição</th><th>Status</th><th style="width:140px;text-align:right;">Saldo</th><th style="width:170px;"></th>'+
    '</tr></thead><tbody>';

    if (!rows.length){
      html += '<tr><td colspan="6" style="color:#64748b;">Nenhum título.</td></tr>';
    } else {
      rows.forEach(r=>{
        const cls = r.status === 'PAGO' ? 'pago' : (r.status === 'PARCIAL' ? 'parcial' : 'aberto');
        const canPay = (r.status !== 'PAGO');

        html += '<tr>'+
          '<td>'+fmtBr(r.dataEmissao)+'</td>'+
          '<td>'+fmtBr(r.dataVencimento)+'</td>'+
          '<td title="'+esc(r.descricao)+'">'+esc(r.descricao)+'</td>'+
          '<td><span class="pill '+cls+'">'+esc(r.status)+'</span></td>'+
          '<td style="text-align:right;">'+money(r.saldoDevedor)+'</td>'+
          '<td style="text-align:right;">'+
            (canPay ? '<button type="button" class="btn btn-primary btn-mini" data-pay="'+r.id+'">Pagar</button> ' : '')+
            '<button type="button" class="btn btn-danger btn-mini" data-del="'+r.id+'">Excluir</button>'+
          '</td>'+
        '</tr>';
      });
    }

    html += '</tbody></table>';
    tbl.innerHTML = html;
  }

  form.addEventListener('submit', async (e)=>{
    e.preventDefault();
    const fd = new FormData(form);
    fd.append('action','save_cp');

    const r = await fetch('api_financeiro_pagar.php', { method:'POST', body: fd });
    const j = await r.json();
    if (!j.success){
      alert(j.message || 'Falha ao salvar.');
      return;
    }
    form.reset();
    document.getElementById('dataEmissao').value = todayYmd();
    document.getElementById('dataVencimento').value = todayYmd();
    await loadTable();
  });

  btnFiltrar.addEventListener('click', loadTable);

  document.body.addEventListener('click', async (e)=>{
    const del = e.target.closest('[data-del]');
    if (del){
      if (!confirm('Excluir este título?')) return;
      const fd = new FormData();
      fd.append('csrf_token', csrf);
      fd.append('action','delete_cp');
      fd.append('id', del.getAttribute('data-del'));
      const r = await fetch('api_financeiro_pagar.php', { method:'POST', body: fd });
      const j = await r.json();
      if (!j.success) alert(j.message || 'Falha ao excluir.');
      await loadTable();
      return;
    }

    const pay = e.target.closest('[data-pay]');
    if (pay){
      const id = pay.getAttribute('data-pay');

      // carrega contas para pagamento
      const rc = await fetch('api_financeiro.php?action=list_contas');
      const jc = await rc.json();

      const contasOptions = (jc.rows||[]).map(c=>'<option value="'+c.id+'">'+esc(c.nome)+' ('+esc(c.tipo)+')</option>').join('');

      const body = `
        <div class="form-grid">
          <div>
            <label class="label">Data pagamento</label>
            <input class="input" type="date" id="pgData" value="${todayYmd()}">
          </div>
          <div>
            <label class="label">Conta</label>
            <select class="input" id="pgConta">${contasOptions}</select>
          </div>
          <div>
            <label class="label">Forma</label>
            <select class="input" id="pgForma">
              <option value="TRANSFERENCIA">Transferência</option>
              <option value="PIX">Pix</option>
              <option value="DINHEIRO">Dinheiro</option>
              <option value="CARTAO">Cartão</option>
              <option value="BOLETO">Boleto</option>
              <option value="OUTRO">Outro</option>
            </select>
          </div>
          <div>
            <label class="label">Valor pago</label>
            <input class="input" type="number" step="0.01" min="0" id="pgValor">
          </div>
          <div class="full" style="grid-column:1/-1;">
            <label class="label">Observações</label>
            <textarea class="input" id="pgObs" rows="3"></textarea>
          </div>
        </div>
      `;

      openModal('Pagar título', body, [
        {text:'Cancelar', className:'btn btn-secondary', onClick: closeModal},
        {text:'Confirmar pagamento', className:'btn btn-primary', onClick: async ()=>{
          const fd = new FormData();
          fd.append('csrf_token', csrf);
          fd.append('action','pay_cp');
          fd.append('idContaPagar', id);
          fd.append('dataPagamento', document.getElementById('pgData').value);
          fd.append('idContaFinanceira', document.getElementById('pgConta').value);
          fd.append('forma', document.getElementById('pgForma').value);
          fd.append('valorPago', document.getElementById('pgValor').value);
          fd.append('observacoes', document.getElementById('pgObs').value);

          const r = await fetch('api_financeiro_pagar.php', { method:'POST', body: fd });
          const j = await r.json();
          if (!j.success){
            alert(j.message || 'Falha ao pagar.');
            return;
          }
          closeModal();
          await loadTable();
        }}
      ]);

      return;
    }
  });

  (async ()=>{
    await loadPlano();
    await loadTable();
  })();
})();
</script>

<?php
$contentHtml = ob_get_clean();
require __DIR__ . '/../partials/layout.php';