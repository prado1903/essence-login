<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../agenda/_lib.php';

auth_require();

$pageTitle = 'Contas a Receber';
$activeKey = 'fin_receber';
$csrf = csrf_token();

ob_start();
?>
<style>
  .row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
  .simple-table{width:100%;border-collapse:collapse}
  .simple-table th{padding:8px;background:#f8fafc;border-bottom:1px solid #e2e8f0;text-align:left;font-weight:900;color:#475569}
  .simple-table td{padding:8px;border-bottom:1px solid #eef2f7;font-weight:800;color:#0f172a}
  .simple-table tr:hover td{background:#f8fafc}
  .pill{display:inline-block;padding:2px 8px;border-radius:999px;font-weight:900;font-size:.8rem;border:1px solid transparent}
  .pill.aberto{background:#fff7ed;border-color:#fed7aa;color:#7c2d12}
  .pill.parcial{background:#eff6ff;border-color:#bfdbfe;color:#1e40af}
  .pill.recebido{background:#ecfdf5;border-color:#86efac;color:#065f46}
  .modal-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.55);display:none;align-items:center;justify-content:center;padding:18px;z-index:9999}
  .modal-backdrop.open{display:flex}
  .modal{width:min(640px,100%);background:#fff;border-radius:14px;padding:16px;box-shadow:0 20px 60px rgba(0,0,0,.35)}
  .modal-header{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:10px}
  .modal-title{margin:0;font-size:1.1rem;font-weight:900}
  .modal-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:12px}
</style>

<section class="card">
  <div class="row" style="justify-content:space-between;margin-bottom:10px;">
    <h3 style="margin:0;">Títulos</h3>
    <div class="row">
      <select class="input" id="fStatus" style="width:180px;">
        <option value="">Todos</option>
        <option value="ABERTO">Abertos</option>
        <option value="PARCIAL">Parciais</option>
        <option value="RECEBIDO">Recebidos</option>
      </select>
      <button class="btn btn-secondary" type="button" id="btnFiltrar">Filtrar</button>
    </div>
  </div>

  <div id="tblCR"></div>
</section>

<div class="modal-backdrop" id="modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title" id="modalTitle">Receber</h3>
      <button type="button" class="btn btn-secondary" id="modalClose" aria-label="Fechar modal">Fechar</button>
    </div>
    <div class="modal-body" id="modalBody"></div>
    <div class="modal-actions" id="modalActions"></div>
  </div>
</div>

<script>
(function(){
  const csrf = <?= json_encode($csrf) ?>;

  const tbl = document.getElementById('tblCR');
  const fStatus = document.getElementById('fStatus');
  const btnFiltrar = document.getElementById('btnFiltrar');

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

  async function loadTable(){
    const params = new URLSearchParams();
    params.set('action','list_cr');
    if (fStatus.value) params.set('status', fStatus.value);

    const r = await fetch('api_financeiro_receber.php?'+params.toString());
    const j = await r.json();
    const rows = j.rows || [];

    let html = '<table class="simple-table"><thead><tr>'+
      '<th>Competência</th><th>Paciente</th><th>Venc.</th><th>Status</th><th style="text-align:right;width:140px;">Saldo</th><th style="width:160px;"></th>'+
    '</tr></thead><tbody>';

    if (!rows.length){
      html += '<tr><td colspan="6" style="color:#64748b;">Nenhum título.</td></tr>';
    } else {
      rows.forEach(r=>{
        const cls = r.status === 'RECEBIDO' ? 'recebido' : (r.status === 'PARCIAL' ? 'parcial' : 'aberto');
        const canReceive = (r.status !== 'RECEBIDO');

        html += '<tr>'+
          '<td>'+esc(r.competenciaTxt)+'</td>'+
          '<td>'+esc(r.nomePaciente)+'</td>'+
          '<td>'+fmtBr(r.dataVencimento)+'</td>'+
          '<td><span class="pill '+cls+'">'+esc(r.status)+'</span></td>'+
          '<td style="text-align:right;">'+money(r.saldoDevedor)+'</td>'+
          '<td style="text-align:right;">'+
            (canReceive ? '<button type="button" class="btn btn-primary btn-mini" data-rec="'+r.id+'">Receber</button> ' : '')+
            '<a class="btn btn-secondary btn-mini" href="fatura_view.php?id='+r.idFatura+'" target="_blank">Ver fatura</a>'+
          '</td>'+
        '</tr>';
      });
    }

    html += '</tbody></table>';
    tbl.innerHTML = html;
  }

  btnFiltrar.addEventListener('click', loadTable);

  document.body.addEventListener('click', async (e)=>{
    const btn = e.target.closest('[data-rec]');
    if (!btn) return;

    const idCR = btn.getAttribute('data-rec');

    // combos contas
    const rc = await fetch('api_financeiro.php?action=list_contas');
    const jc = await rc.json();
    const contasOptions = (jc.rows||[]).map(c=>'<option value="'+c.id+'">'+esc(c.nome)+' ('+esc(c.tipo)+')</option>').join('');

    const body = `
      <div class="form-grid">
        <div>
          <label class="label">Data recebimento</label>
          <input class="input" type="date" id="rxData" value="<?= date('Y-m-d') ?>">
        </div>
        <div>
          <label class="label">Conta</label>
          <select class="input" id="rxConta">${contasOptions}</select>
        </div>
        <div>
          <label class="label">Forma</label>
          <select class="input" id="rxForma">
            <option value="PIX">Pix</option>
            <option value="DINHEIRO">Dinheiro</option>
            <option value="TRANSFERENCIA">Transferência</option>
            <option value="CARTAO">Cartão</option>
            <option value="BOLETO">Boleto</option>
            <option value="OUTRO">Outro</option>
          </select>
        </div>
        <div>
          <label class="label">Valor recebido</label>
          <input class="input" type="number" step="0.01" min="0" id="rxValor">
        </div>
        <div class="full" style="grid-column:1/-1;">
          <label class="label">Observações</label>
          <textarea class="input" id="rxObs" rows="3"></textarea>
        </div>
      </div>
    `;

    openModal('Receber título', body, [
      {text:'Cancelar', className:'btn btn-secondary', onClick: closeModal},
      {text:'Confirmar', className:'btn btn-primary', onClick: async ()=>{
        const fd = new FormData();
        fd.append('csrf_token', csrf);
        fd.append('action','receive_cr');
        fd.append('idContaReceber', idCR);
        fd.append('dataPagamento', document.getElementById('rxData').value);
        fd.append('idContaFinanceira', document.getElementById('rxConta').value);
        fd.append('forma', document.getElementById('rxForma').value);
        fd.append('valorPago', document.getElementById('rxValor').value);
        fd.append('observacoes', document.getElementById('rxObs').value);

        const r = await fetch('api_financeiro_receber.php', {method:'POST', body: fd});
        const j = await r.json();
        if (!j.success){
          alert(j.message || 'Falha ao receber.');
          return;
        }
        closeModal();
        await loadTable();
      }}
    ]);
  });

  loadTable();
})();
</script>

<?php
$contentHtml = ob_get_clean();
require __DIR__ . '/../partials/layout.php';