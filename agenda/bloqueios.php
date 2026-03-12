<?php
declare(strict_types=1);

$extraCss = [];
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../helpers.php';

auth_require();

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

$pageTitle = 'Feriados e Férias';
$activeKey = 'cad_bloqueios';

$csrf = csrf_token();
$mes = $_GET['mes'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', (string)$mes)) $mes = date('Y-m');

ob_start();
?>
<style>
/* Layout principal */
.layout-main{display:grid;grid-template-columns:1.15fr .85fr;gap:14px}
@media(max-width:1000px){.layout-main{grid-template-columns:1fr}}

.tabs{display:flex;gap:8px;flex-wrap:wrap}
.tab-btn{border:1px solid #cbd5e1;background:#fff;border-radius:999px;padding:8px 12px;font-weight:900;color:#0f172a;cursor:pointer}
.tab-btn.active{background:#0f172a;color:#fff;border-color:#0f172a}

.panel{display:none;width:100%}
.panel.active{display:block}

.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;width:100%}
.form-grid .full{grid-column:1/-1}
@media(max-width:900px){.form-grid{grid-template-columns:1fr}}

.label{display:block;margin-bottom:6px;font-weight:800;color:#334155}
.input{width:100%;height:40px;border-radius:10px;border:1px solid #cbd5e1;padding:0 12px;background:#fff}
textarea.input{height:auto;padding:10px 12px}

.row{display:flex;gap:10px;align-items:center}
.badge{display:inline-flex;align-items:center;gap:8px;font-weight:900;font-size:.8rem;border-radius:999px;padding:4px 10px;border:1px solid transparent}
.badge.feriado{background:#FEF3C7;color:#92400E;border-color:#FDE68A}
.badge.ferias{background:#DBEAFE;color:#1E40AF;border-color:#BFDBFE}

.btns{display:flex;gap:10px;flex-wrap:wrap;justify-content:flex-end;margin-top:10px}
.btn{height:40px;border-radius:10px;border:1px solid #cbd5e1;background:#fff;padding:0 14px;font-weight:900;cursor:pointer}
.btn-primary{background:#0f172a;color:#fff;border-color:#0f172a}
.btn-danger{background:#b91c1c;color:#fff;border-color:#b91c1c}
.btn-secondary{background:#f8fafc}
.btn:disabled{opacity:.6;cursor:not-allowed}
.btn-mini{height:32px;padding:0 10px;border-radius:10px}

/* Grid de duas colunas iguais */
.grid-half{display:grid;grid-template-columns:1fr 1fr;gap:12px;width:100%}
@media(max-width:900px){.grid-half{grid-template-columns:1fr}}

/* Calendário */
.calendar{border:1px solid #e2e8f0;border-radius:14px;background:#fff;overflow:hidden}
.cal-head{display:flex;align-items:center;justify-content:space-between;padding:12px;border-bottom:1px solid #e2e8f0}
.cal-head strong{font-size:1rem}
.cal-grid{display:grid;grid-template-columns:repeat(7,1fr)}
.cal-weekday{padding:10px 8px;background:#f8fafc;border-bottom:1px solid #e2e8f0;font-weight:900;color:#334155;text-align:center}
.cal-day{min-height:64px;border-bottom:1px solid #f1f5f9;border-right:1px solid #f1f5f9;padding:8px;position:relative;cursor:pointer;user-select:none}
.cal-day:nth-child(7n){border-right:none}
.cal-day .n{font-weight:1000;color:#0f172a}
.cal-day.muted{cursor:default}
.cal-day.muted .n{color:#94a3b8}
.cal-day .dots{position:absolute;right:6px;bottom:6px;display:flex;gap:6px}
.dot{width:10px;height:10px;border-radius:999px;border:1px solid rgba(0,0,0,.08)}
.dot.feriado{background:#F59E0B}
.dot.ferias{background:#3B82F6}
.cal-day.bg-feriado{background:#FFFBEB}
.cal-day.bg-ferias{background:#EFF6FF}

/* Destaque da seleção de férias (novo) */
.cal-day.sel-start,
.cal-day.sel-end{
  outline:3px solid #2563eb;
  outline-offset:-3px;
  background:#dbeafe !important;
}
.cal-day.sel-range{
  background:#eff6ff !important;
}
.cal-day.sel-start::after,
.cal-day.sel-end::after{
  content:'';
  position:absolute;
  left:6px;
  top:6px;
  width:10px;
  height:10px;
  border-radius:999px;
  background:#2563eb;
  border:1px solid rgba(0,0,0,.08);
}

/* Tabelas */
.simple-table{width:100%;border-collapse:collapse}
.simple-table th{padding:8px;background:#f8fafc;border-bottom:1px solid #e2e8f0;text-align:left;font-weight:900;color:#475569}
.simple-table td{padding:8px;border-bottom:1px solid #eef2f7;font-weight:800;color:#0f172a}
.simple-table tr:hover td{background:#f8fafc}

/* Modal */
.modal-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.55);display:none;align-items:center;justify-content:center;padding:18px;z-index:9999}
.modal-backdrop.open{display:flex}
.modal{width:min(640px,100%);background:#fff;border-radius:14px;padding:16px;box-shadow:0 20px 60px rgba(0,0,0,.35)}
.modal-header{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:10px}
.modal-title{margin:0;font-size:1.1rem;font-weight:900}
.modal-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:12px}
.alert-box{background:#fff7ed;border:1px solid #fed7aa;color:#7c2d12;border-radius:12px;padding:12px;font-weight:800}
.success-box{background:#ecfdf5;border:1px solid #86efac;color:#065f46;border-radius:12px;padding:12px;font-weight:800}
</style>

<section class="card">
  <div class="layout-main">
    <div>
      <div class="tabs" role="tablist" aria-label="Bloqueios">
        <button class="tab-btn active" type="button" data-tab="feriados">Feriados</button>
        <button class="tab-btn" type="button" data-tab="ferias">Férias</button>
      </div>

      <div id="panel-feriados" class="panel active" style="margin-top:12px;">
        <form id="formFeriado">
          <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
          <input type="hidden" name="id" id="feriado_id" value="">

          <div class="form-grid">
            <div>
              <label class="label">Tipo</label>
              <select class="input" name="tipo" id="feriado_tipo">
                <option value="FIXO">Feriado Fixo (data completa)</option>
                <option value="MOVEL">Feriado Móvel (dia/mês)</option>
              </select>
            </div>

            <div>
              <label class="label">Descrição</label>
              <input class="input" name="descricao" id="feriado_desc" maxlength="120" placeholder="Ex.: Natal, Carnaval..." required>
            </div>

            <div id="boxMovelDia">
              <label class="label">Dia</label>
              <input class="input" type="number" min="1" max="31" name="dia" id="feriado_dia" value="1">
            </div>

            <div id="boxMovelMes">
              <label class="label">Mês</label>
              <input class="input" type="number" min="1" max="12" name="mes" id="feriado_mes" value="1">
            </div>

            <div id="boxFixoData" class="full" style="display:none;">
              <label class="label">Data completa</label>
              <input class="input" type="date" name="dataCompleta" id="feriado_dataCompleta">
            </div>

            <div class="full">
              <small style="color:#64748b;font-weight:800">
                FIXO: considera a data completa (vale apenas para o ano selecionado).
                MÓVEL: considera somente dia e mês (vale para todos os anos).
              </small>
            </div>
          </div>

          <div class="btns">
            <button class="btn btn-primary" type="submit" id="feriado_salvar">Salvar feriado</button>
          </div>
        </form>

        <div style="margin-top:14px;">
          <div class="row" style="justify-content:space-between;gap:10px;flex-wrap:wrap;">
            <h3 style="margin:0;">Feriados cadastrados</h3>
            <input class="input" id="buscaFeriado" placeholder="Pesquisar feriados..." style="max-width:320px;" aria-label="Pesquisar feriados">
          </div>

          <div class="grid-half" style="margin-top:10px;">
            <div class="card" style="margin:0;">
              <h4 style="margin:0 0 10px 0;">Fixos (data completa)</h4>
              <div id="tblFeriadosFixos"></div>
            </div>

            <div class="card" style="margin:0;">
              <h4 style="margin:0 0 10px 0;">Móveis (dia/mês)</h4>
              <div id="tblFeriadosMoveis"></div>
            </div>
          </div>
        </div>
      </div>

      <div id="panel-ferias" class="panel" style="margin-top:12px;">
        <form id="formFerias">
          <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
          <input type="hidden" name="id" id="ferias_id" value="">

          <div class="form-grid">
            <div>
              <label class="label">Data início</label>
              <input class="input" type="date" name="dataInicio" id="ferias_inicio" required>
            </div>

            <div>
              <label class="label">Data fim</label>
              <input class="input" type="date" name="dataFim" id="ferias_fim" required>
            </div>

            <div class="full">
              <label class="label">Descrição (opcional)</label>
              <input class="input" name="descricao" id="ferias_desc" maxlength="120" placeholder="Ex.: Recesso de julho">
            </div>

            <div class="full">
              <small style="color:#64748b;font-weight:800">
                O período inteiro será tratado como férias (incluindo início e fim).
              </small>
            </div>
          </div>

          <div class="btns">
            <button class="btn btn-primary" type="submit" id="ferias_salvar">Salvar férias</button>
          </div>
        </form>

        <div style="margin-top:14px;">
          <div class="row" style="justify-content:space-between;gap:10px;flex-wrap:wrap;">
            <h3 style="margin:0;">Férias cadastradas</h3>
            <input class="input" id="buscaFerias" placeholder="Pesquisar férias..." style="max-width:320px;" aria-label="Pesquisar férias">
          </div>
          <div id="tblFerias" style="margin-top:8px;"></div>
        </div>
      </div>
    </div>

    <div>
      <div class="row" style="justify-content:flex-start;gap:10px;flex-wrap:wrap;margin-bottom:10px;">
        <span class="badge feriado">Feriado</span>
        <span class="badge ferias">Férias</span>
      </div>

      <div class="calendar" id="calendarBox">
        <div class="cal-head">
          <button class="btn btn-secondary" type="button" id="calPrev" aria-label="Mês anterior">◀</button>
          <strong id="calTitle"></strong>
          <button class="btn btn-secondary" type="button" id="calNext" aria-label="Próximo mês">▶</button>
        </div>

        <div class="cal-grid" id="calWeekdays"></div>
        <div class="cal-grid" id="calDays"></div>
      </div>

      <div style="margin-top:10px;color:#64748b;font-weight:800">
        Dica: em Férias, selecione início e fim com 2 cliques no calendário.
      </div>
    </div>
  </div>
</section>

<div class="modal-backdrop" id="modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title" id="modalTitle">Aviso</h3>
      <button type="button" class="btn btn-secondary" id="modalClose" aria-label="Fechar modal">Fechar</button>
    </div>
    <div class="modal-body" id="modalBody"></div>
    <div class="modal-actions" id="modalActions"></div>
  </div>
</div>

<script>
(function(){
  const csrf = <?= json_encode($csrf) ?>;
  let currentMonth = <?= json_encode($mes) ?>;

  // Tabs
  const tabBtns = document.querySelectorAll('.tab-btn');
  const panelFeriados = document.getElementById('panel-feriados');
  const panelFerias = document.getElementById('panel-ferias');

  // Modal (A11y + foco)
  const modal = document.getElementById('modal');
  const modalTitle = document.getElementById('modalTitle');
  const modalBody = document.getElementById('modalBody');
  const modalActions = document.getElementById('modalActions');
  const modalClose = document.getElementById('modalClose');
  let lastFocusEl = null;

  function openModal(title, bodyHtml, actions){
    lastFocusEl = document.activeElement;

    modalTitle.textContent = title;
    modalBody.innerHTML = bodyHtml || '';
    modalActions.innerHTML = '';

    (actions || []).forEach((a, idx) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = a.className || 'btn btn-secondary';
      b.textContent = a.text || 'OK';
      if (a.ariaLabel) b.setAttribute('aria-label', a.ariaLabel);
      b.addEventListener('click', () => { if (a.onClick) a.onClick(); });
      modalActions.appendChild(b);

      if (idx === 0) setTimeout(()=>b.focus(), 0);
    });

    modal.classList.add('open');
  }

  function closeModal(){
    modal.classList.remove('open');
    if (lastFocusEl && typeof lastFocusEl.focus === 'function') setTimeout(()=>lastFocusEl.focus(), 0);
  }

  modalClose.addEventListener('click', closeModal);
  modal.addEventListener('click', (e)=>{ if (e.target === modal) closeModal(); });
  document.addEventListener('keydown', (e)=>{ if (e.key === 'Escape' && modal.classList.contains('open')) closeModal(); });

  // Helpers
  function monthAdd(ym, delta){
    const [y,m] = String(ym).split('-').map(Number);
    const dt = new Date(y, (m||1)-1, 1);
    dt.setMonth(dt.getMonth()+delta);
    return dt.getFullYear() + '-' + String(dt.getMonth()+1).padStart(2,'0');
  }
  function monthTitlePt(ym){
    const [y,m] = String(ym).split('-').map(Number);
    const names = ['Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];
    return names[(m||1)-1] + ' ' + y;
  }
  function daysInMonth(ym){
    const [y,m] = String(ym).split('-').map(Number);
    return new Date(y, m, 0).getDate();
  }
  function firstWeekdayIndex(ym){
    const [y,m] = String(ym).split('-').map(Number);
    return new Date(y, (m||1)-1, 1).getDay();
  }
  function diasNoMes(ano, mes){ return new Date(ano, mes, 0).getDate(); }
  function filtraTexto(s){ return String(s||'').toLowerCase().trim(); }
  function fmtBr(ymd){
    if (!ymd) return '';
    const m = String(ymd).match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (!m) return String(ymd);
    return m[3] + '/' + m[2] + '/' + m[1];
  }
  function escapeHtml(s){
    return String(s||'')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#039;");
  }

  // Refs
  const buscaFeriado = document.getElementById('buscaFeriado');
  const buscaFerias = document.getElementById('buscaFerias');

  const tblFixos = document.getElementById('tblFeriadosFixos');
  const tblMoveis = document.getElementById('tblFeriadosMoveis');
  const tblFerias = document.getElementById('tblFerias');

  // Form feriado
  const formFeriado = document.getElementById('formFeriado');
  const feriadoTipo = document.getElementById('feriado_tipo');
  const feriadoDesc = document.getElementById('feriado_desc');
  const feriadoDia = document.getElementById('feriado_dia');
  const feriadoMes = document.getElementById('feriado_mes');
  const feriadoDataCompleta = document.getElementById('feriado_dataCompleta');

  const boxMovelDia = document.getElementById('boxMovelDia');
  const boxMovelMes = document.getElementById('boxMovelMes');
  const boxFixoData = document.getElementById('boxFixoData');

  // Form férias
  const formFerias = document.getElementById('formFerias');
  const feriasId = document.getElementById('ferias_id');
  const feriasInicio = document.getElementById('ferias_inicio');
  const feriasFim = document.getElementById('ferias_fim');
  const feriasDesc = document.getElementById('ferias_desc');

  // Calendário
  const calPrev = document.getElementById('calPrev');
  const calNext = document.getElementById('calNext');
  const calTitle = document.getElementById('calTitle');
  const calWeekdays = document.getElementById('calWeekdays');
  const calDays = document.getElementById('calDays');

  // Tabs
  tabBtns.forEach(b=>{
    b.addEventListener('click', ()=>{
      tabBtns.forEach(x=>x.classList.remove('active'));
      b.classList.add('active');
      const tab = b.dataset.tab;
      panelFeriados.classList.toggle('active', tab === 'feriados');
      panelFerias.classList.toggle('active', tab === 'ferias');
    });
  });

  function updateFeriadoTipo(){
    const isFixo = (feriadoTipo.value === 'FIXO'); // FIXO = data completa
    boxFixoData.style.display = isFixo ? '' : 'none';
    boxMovelDia.style.display = isFixo ? 'none' : '';
    boxMovelMes.style.display = isFixo ? 'none' : '';
    if (!isFixo) feriadoDataCompleta.value = '';
  }
  feriadoTipo.addEventListener('change', updateFeriadoTipo);
  updateFeriadoTipo();

  // State
  let feriadosAll = [];
  let feriasAll = [];

  function aplicarDestaqueSelecaoFerias(){
    const ini = feriasInicio.value || '';
    const fim = feriasFim.value || '';

    calDays.querySelectorAll('.cal-day').forEach(cell=>{
      cell.classList.remove('sel-start','sel-end','sel-range');
      const key = cell.dataset.date || '';
      if (!key || cell.classList.contains('muted')) return;

      if (ini && key === ini) cell.classList.add('sel-start');
      if (fim && key === fim) cell.classList.add('sel-end');

      if (ini && fim && key >= ini && key <= fim) cell.classList.add('sel-range');
    });
  }

  function renderTabelaFeriados(el, rows, mode){
    const html = [];
    html.push('<table class="simple-table">');
    html.push('<thead><tr><th>Data</th><th style="width:90px;"></th></tr></thead>');
    html.push('<tbody>');

    if (!rows.length){
      html.push('<tr><td colspan="2" style="color:#64748b;">Nenhum registro.</td></tr>');
    } else {
      rows.forEach(r=>{
        let dataTxt = '';
        const tooltip = escapeHtml(r.descricao || '');

        if (mode === 'FIXO') dataTxt = fmtBr(String(r.dataCompleta || ''));
        else dataTxt = String(r.dia).padStart(2,'0') + '/' + String(r.mes).padStart(2,'0');

        html.push('<tr>');
        html.push('<td title="'+tooltip+'">'+dataTxt+'</td>');
        html.push('<td style="text-align:right;"><button type="button" class="btn btn-danger btn-mini" data-del-feriado="'+r.id+'" aria-label="Excluir feriado">Excluir</button></td>');
        html.push('</tr>');
      });
    }

    html.push('</tbody></table>');
    el.innerHTML = html.join('');
  }

  function aplicarFiltroFeriados(){
    const q = filtraTexto(buscaFeriado.value);

    const fixos = feriadosAll.filter(r => r.tipo === 'FIXO');
    const moveis = feriadosAll.filter(r => r.tipo === 'MOVEL');

    const fixosF = !q ? fixos : fixos.filter(r => filtraTexto(r.descricao).includes(q) || filtraTexto(r.dataCompleta).includes(q));
    const moveisF = !q ? moveis : moveis.filter(r => filtraTexto(r.descricao).includes(q) || (String(r.dia).padStart(2,'0')+'/'+String(r.mes).padStart(2,'0')).includes(q));

    renderTabelaFeriados(tblFixos, fixosF, 'FIXO');
    renderTabelaFeriados(tblMoveis, moveisF, 'MOVEL');
  }

  function renderFeriasTabela(rows){
    const q = filtraTexto(buscaFerias.value);
    const filtered = !q ? rows : rows.filter(r =>
      filtraTexto(r.descricao).includes(q) ||
      filtraTexto(r.dataInicio).includes(q) ||
      filtraTexto(r.dataFim).includes(q)
    );

    const html = [];
    html.push('<table class="simple-table">');
    html.push('<thead><tr><th>Data Início</th><th>Data Final</th><th>Descrição</th><th style="width:90px;"></th></tr></thead>');
    html.push('<tbody>');

    if (!filtered.length){
      html.push('<tr><td colspan="4" style="color:#64748b;">Nenhum registro.</td></tr>');
    } else {
      filtered.forEach(r=>{
        html.push('<tr>');
        html.push('<td>'+fmtBr(r.dataInicio)+'</td>');
        html.push('<td>'+fmtBr(r.dataFim)+'</td>');
        html.push('<td>'+escapeHtml(r.descricao || '—')+'</td>');
        html.push('<td style="text-align:right;"><button type="button" class="btn btn-danger btn-mini" data-del-ferias="'+r.id+'" aria-label="Excluir férias">Excluir</button></td>');
        html.push('</tr>');
      });
    }

    html.push('</tbody></table>');
    tblFerias.innerHTML = html.join('');
  }

  if (buscaFeriado) buscaFeriado.addEventListener('input', aplicarFiltroFeriados);
  if (buscaFerias) buscaFerias.addEventListener('input', ()=>renderFeriasTabela(feriasAll));

  // DELETE: feriados (delegação robusta)
  document.body.addEventListener('click', (e)=>{
    const btn = e.target.closest('[data-del-feriado]');
    if (!btn) return;

    e.preventDefault();
    e.stopPropagation();
    if (typeof e.stopImmediatePropagation === 'function') e.stopImmediatePropagation();

    const id = btn.getAttribute('data-del-feriado');

    openModal('Excluir feriado', '<div class="alert-box">Confirma excluir este feriado?</div>', [
      {text:'Cancelar', className:'btn btn-secondary', ariaLabel:'Cancelar', onClick: closeModal},
      {text:'Excluir', className:'btn btn-danger', ariaLabel:'Confirmar exclusão', onClick: ()=>{
        fetch('api_feriados_delete.php', {
          method:'POST',
          headers:{'Content-Type':'application/x-www-form-urlencoded'},
          body: new URLSearchParams({csrf_token: csrf, id: String(id)})
        })
        .then(async (resp)=>{
          let j;
          try { j = await resp.json(); }
          catch { j = {success:false, message:'Resposta inválida do servidor.'}; }

          if (!j.success){
            openModal('Atenção', '<div class="alert-box">'+(j.message||'Falha ao excluir.')+'</div>', [
              {text:'OK', className:'btn btn-secondary', ariaLabel:'Fechar', onClick: closeModal}
            ]);
            return;
          }

          openModal('Concluído', '<div class="success-box">Excluído com sucesso.</div>', [
            {text:'OK', className:'btn btn-primary', ariaLabel:'Fechar', onClick: ()=>{
              closeModal();
              loadAll();
            }}
          ]);
        })
        .catch(()=>{
          openModal('Atenção', '<div class="alert-box">Falha de comunicação ao excluir feriado.</div>', [
            {text:'OK', className:'btn btn-secondary', ariaLabel:'Fechar', onClick: closeModal}
          ]);
        });
      }}
    ]);
  });

  // DELETE: férias (delegação robusta)
  document.body.addEventListener('click', (e)=>{
    const btn = e.target.closest('[data-del-ferias]');
    if (!btn) return;

    e.preventDefault();
    e.stopPropagation();
    if (typeof e.stopImmediatePropagation === 'function') e.stopImmediatePropagation();

    const id = btn.getAttribute('data-del-ferias');

    openModal('Excluir férias', '<div class="alert-box">Confirma excluir este período de férias?</div>', [
      {text:'Cancelar', className:'btn btn-secondary', ariaLabel:'Cancelar', onClick: closeModal},
      {text:'Excluir', className:'btn btn-danger', ariaLabel:'Confirmar exclusão', onClick: ()=>{
        fetch('api_ferias_delete.php', {
          method:'POST',
          headers:{'Content-Type':'application/x-www-form-urlencoded'},
          body: new URLSearchParams({csrf_token: csrf, id: String(id)})
        })
        .then(async (resp)=>{
          let j;
          try { j = await resp.json(); }
          catch { j = {success:false, message:'Resposta inválida do servidor.'}; }

          if (!j.success){
            openModal('Atenção', '<div class="alert-box">'+(j.message||'Falha ao excluir.')+'</div>', [
              {text:'OK', className:'btn btn-secondary', ariaLabel:'Fechar', onClick: closeModal}
            ]);
            return;
          }

          openModal('Concluído', '<div class="success-box">Excluído com sucesso.</div>', [
            {text:'OK', className:'btn btn-primary', ariaLabel:'Fechar', onClick: ()=>{
              closeModal();
              loadAll();
            }}
          ]);
        })
        .catch(()=>{
          openModal('Atenção', '<div class="alert-box">Falha de comunicação ao excluir férias.</div>', [
            {text:'OK', className:'btn btn-secondary', ariaLabel:'Fechar', onClick: closeModal}
          ]);
        });
      }}
    ]);
  });

  // Save feriado
  formFeriado.addEventListener('submit', (e)=>{
    e.preventDefault();
    const tipo = feriadoTipo.value;
    const desc = feriadoDesc.value.trim();

    if (!desc){
      openModal('Atenção', '<div class="alert-box">Informe a descrição do feriado.</div>', [
        {text:'OK', className:'btn btn-secondary', ariaLabel:'Fechar', onClick: closeModal}
      ]);
      return;
    }

    if (tipo === 'FIXO'){
      if (!feriadoDataCompleta.value){
        openModal('Atenção', '<div class="alert-box">Informe a data completa do feriado fixo.</div>', [
          {text:'OK', className:'btn btn-secondary', ariaLabel:'Fechar', onClick: closeModal}
        ]);
        return;
      }
    } else {
      const d = parseInt(feriadoDia.value || '0', 10);
      const m = parseInt(feriadoMes.value || '0', 10);

      if (m < 1 || m > 12){
        openModal('Atenção', '<div class="alert-box">Mês inválido.</div>', [{text:'OK', className:'btn btn-secondary', onClick: closeModal}]);
        return;
      }
      if (d < 1 || d > 31){
        openModal('Atenção', '<div class="alert-box">Dia inválido.</div>', [{text:'OK', className:'btn btn-secondary', onClick: closeModal}]);
        return;
      }
      const max = diasNoMes(2024, m);
      if (d > max){
        openModal('Atenção', '<div class="alert-box">Dia '+d+' não existe no mês '+m+'.</div>', [{text:'OK', className:'btn btn-secondary', onClick: closeModal}]);
        return;
      }
    }

    fetch('api_feriados_save.php', {
      method:'POST',
      headers:{'Content-Type':'application/x-www-form-urlencoded'},
      body: new URLSearchParams({
        csrf_token: csrf,
        id: '',
        tipo: tipo,
        descricao: desc,
        dia: feriadoDia.value || '',
        mes: feriadoMes.value || '',
        dataCompleta: feriadoDataCompleta.value || ''
      })
    })
    .then(r=>r.json())
    .then(j=>{
      if (!j.success){
        openModal('Atenção', '<div class="alert-box">'+(j.message||'Falha ao salvar feriado.')+'</div>', [{text:'OK', className:'btn btn-secondary', onClick: closeModal}]);
        return;
      }
      openModal('Salvo', '<div class="success-box">'+(j.message||'Feriado salvo com sucesso.')+'</div>', [{text:'OK', className:'btn btn-primary', onClick: closeModal}]);
      feriadoDesc.value = '';
      if (tipo === 'FIXO') feriadoDataCompleta.value = '';
      loadAll();
    });
  });

  // Save férias
  formFerias.addEventListener('submit', (e)=>{
    e.preventDefault();

    const ini = feriasInicio.value;
    const fim = feriasFim.value;
    const desc = feriasDesc.value.trim();

    if (!ini || !fim){
      openModal('Atenção', '<div class="alert-box">Informe a data de início e fim.</div>', [{text:'OK', className:'btn btn-secondary', onClick: closeModal}]);
      return;
    }
    if (fim < ini){
      openModal('Atenção', '<div class="alert-box">Data fim não pode ser menor que data início.</div>', [{text:'OK', className:'btn btn-secondary', onClick: closeModal}]);
      return;
    }

    fetch('api_ferias_save.php', {
      method:'POST',
      headers:{'Content-Type':'application/x-www-form-urlencoded'},
      body: new URLSearchParams({
        csrf_token: csrf,
        id: feriasId.value || '',
        dataInicio: ini,
        dataFim: fim,
        descricao: desc
      })
    })
    .then(r=>r.json())
    .then(j=>{
      if (!j.success){
        openModal('Atenção', '<div class="alert-box">'+(j.message||'Falha ao salvar férias.')+'</div>', [{text:'OK', className:'btn btn-secondary', onClick: closeModal}]);
        return;
      }
      openModal('Salvo', '<div class="success-box">'+(j.message||'Férias salvas com sucesso.')+'</div>', [{text:'OK', className:'btn btn-primary', onClick: closeModal}]);
      feriasInicio.value = '';
      feriasFim.value = '';
      feriasDesc.value = '';
      aplicarDestaqueSelecaoFerias();
      loadAll();
    });
  });

  // Calendário
  function renderCalendar(ym, map){
    calTitle.textContent = monthTitlePt(ym);

    const weekdays = ['Dom','Seg','Ter','Qua','Qui','Sex','Sáb'];
    calWeekdays.innerHTML = '';
    weekdays.forEach(w=>{
      const d = document.createElement('div');
      d.className = 'cal-weekday';
      d.textContent = w;
      calWeekdays.appendChild(d);
    });

    const dim = daysInMonth(ym);
    const first = firstWeekdayIndex(ym);
    calDays.innerHTML = '';

    const prevYm = monthAdd(ym, -1);
    const prevDim = daysInMonth(prevYm);
    for (let i=0; i<first; i++){
      const dayNum = prevDim - (first-1-i);
      const cell = document.createElement('div');
      cell.className = 'cal-day muted';
      cell.innerHTML = '<div class="n">'+dayNum+'</div>';
      calDays.appendChild(cell);
    }

    for (let d=1; d<=dim; d++){
      const key = ym + '-' + String(d).padStart(2,'0');
      const flags = map[key] || {feriado:false, ferias:false};

      const cell = document.createElement('div');
      cell.className = 'cal-day';
      cell.dataset.date = key;

      if (flags.feriado) cell.classList.add('bg-feriado');
      if (flags.ferias) cell.classList.add('bg-ferias');

      const dots = [];
      if (flags.feriado) dots.push('<span class="dot feriado" title="Feriado"></span>');
      if (flags.ferias) dots.push('<span class="dot ferias" title="Férias"></span>');

      cell.innerHTML = '<div class="n">'+d+'</div>' + (dots.length ? '<div class="dots">'+dots.join('')+'</div>' : '');

      cell.addEventListener('click', ()=>{
        const tabFeriadosAtivo = panelFeriados.classList.contains('active');
        const tabFeriasAtivo = panelFerias.classList.contains('active');

        if (tabFeriadosAtivo){
          feriadoTipo.value = 'FIXO';
          updateFeriadoTipo();
          feriadoDataCompleta.value = key;
          feriadoDesc.focus();
          return;
        }

        if (tabFeriasAtivo){
          if (!feriasInicio.value){
            feriasInicio.value = key;
            feriasFim.value = '';
            aplicarDestaqueSelecaoFerias();
            feriasDesc.focus();
            return;
          }
          if (!feriasFim.value){
            if (key < feriasInicio.value){
              feriasFim.value = feriasInicio.value;
              feriasInicio.value = key;
            } else {
              feriasFim.value = key;
            }
            aplicarDestaqueSelecaoFerias();
            return;
          }

          feriasInicio.value = key;
          feriasFim.value = '';
          aplicarDestaqueSelecaoFerias();
          feriasDesc.focus();
        }
      });

      calDays.appendChild(cell);
    }

    const totalCells = calDays.children.length;
    const rem = totalCells % 7;
    if (rem !== 0){
      for (let i=0; i<(7-rem); i++){
        const cell = document.createElement('div');
        cell.className = 'cal-day muted';
        cell.innerHTML = '<div class="n"> </div>';
        calDays.appendChild(cell);
      }
    }

    aplicarDestaqueSelecaoFerias();
  }

  function loadCalendar(){
    return fetch('api_bloqueios_calendario.php?mes='+encodeURIComponent(currentMonth))
      .then(r=>r.json())
      .then(j=>{
        const map = (j && j.success && j.map) ? j.map : {};
        renderCalendar(currentMonth, map);
      });
  }

  function loadFeriados(){
    return fetch('api_feriados_list.php')
      .then(r=>r.json())
      .then(j=>{
        feriadosAll = (j && j.success && Array.isArray(j.rows)) ? j.rows : [];
        aplicarFiltroFeriados();
      });
  }

  function loadFerias(){
    return fetch('api_ferias_list.php')
      .then(r=>r.json())
      .then(j=>{
        feriasAll = (j && j.success && Array.isArray(j.rows)) ? j.rows : [];
        renderFeriasTabela(feriasAll);
      });
  }

  function loadAll(){
    return Promise.all([loadFeriados(), loadFerias(), loadCalendar()]);
  }

  calPrev.addEventListener('click', ()=>{ currentMonth = monthAdd(currentMonth, -1); loadCalendar(); });
  calNext.addEventListener('click', ()=>{ currentMonth = monthAdd(currentMonth, +1); loadCalendar(); });

  feriasInicio.addEventListener('change', aplicarDestaqueSelecaoFerias);
  feriasFim.addEventListener('change', aplicarDestaqueSelecaoFerias);

  loadAll();
})();
</script>

<?php
$contentHtml = ob_get_clean();
require __DIR__ . '/../partials/layout.php';