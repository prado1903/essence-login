<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';

auth_require();

$pageTitle = 'Dashboard Financeiro';
$activeKey = 'fin_dashboard';

ob_start();
?>
<style>
  /* Blindagem geral contra overflow quando o menu lateral muda */
  .dash-wrapper{
    width:97%;
    max-width:97%;
    box-sizing:border-box;
    overflow-x:hidden;
    display:flex;
    flex-direction:column;
    gap:14px;
  }

  /* Desktop: 25% cards + 75% conteúdo */
  .top-row{
    display:grid;
    grid-template-columns:30% 70%;
    gap:14px;
    align-items:start;
    width:100%;
    max-width:100%;
  }
  .top-row > *{min-width:0;} /* CRÍTICO */

  /* Área principal (75%) */
  .main-content{
    display:flex;
    flex-direction:column;
    gap:14px;
    min-width:0;
    max-width:97%;
  }

  /* Pizza 60% / Saldos 40% */
  .mid-row{
    display:grid;
    grid-template-columns:57% 40%;
    gap:14px;
    width:100%;
    max-width:100%;
    align-items:stretch;
  }
  .mid-row > *{min-width:0;} /* CRÍTICO */

  /* Próximos 50/50 (FULL WIDTH da página) */
  .bottom-row{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:12px;
    width:98%;
    max-width:98%;
    align-items:stretch;
  }
  .bottom-row > *{min-width:0;}

  @media(max-width:1100px){
    .top-row,.mid-row,.bottom-row{grid-template-columns:1fr;}
  }

  /* KPIs */
  .kpi-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
  @media(max-width:1100px){.kpi-grid{grid-template-columns:1fr}}
  .kpi-col{display:flex;flex-direction:column;gap:10px}
  .kpi-title{margin:0;font-weight:1000;color:#0f172a}

  .kpi-card{border-radius:14px;padding:10px 12px;border:1px solid transparent}
  .kpi-card.rec{background:linear-gradient(135deg,#ecfdf5 0%,#bbf7d0 100%);border-color:#86efac}
  .kpi-card.pag{background:linear-gradient(135deg,#fef2f2 0%,#fecaca 100%);border-color:#fca5a5}

  .kpi-label{color:#064e3b;font-weight:1000;font-size:.75rem;text-transform:uppercase;opacity:.85}
  .kpi-label.pag{color:#7f1d1d}

  .kpi-value{font-weight:1000;font-size:1.15rem;margin-top:6px;letter-spacing:.2px}
  .kpi-value.green{color:#166534}
  .kpi-value.red{color:#991b1b}

  /* Painéis */
  .panel{
    border:1px solid #e2e8f0;
    border-radius:14px;
    background:#fff;
    padding:14px;
    box-sizing:border-box;
    overflow:hidden; /* evita canvas/tabela estourar */
    min-width:0;     /* CRÍTICO para grid/flex */
    max-width:98%;
  }
  .panel-title{margin:0 0 10px 0;font-weight:1000;color:#0f172a}
  .muted{color:#64748b;font-weight:900}

  /* Canvas: nunca maior que o container */
  canvas{max-width:100% !important;}

  .chart-box{height:320px;position:relative;width:98%}
  @media(max-width:1100px){.chart-box{height:280px}}
  .chart-box-small{height:320px;position:relative;width:98%}
  @media(max-width:1100px){.chart-box-small{height:280px}}

  /* Tabelas premium */
  .tbl-wrap{width:98%;max-width:98%;overflow:hidden;}
  .tbl{
    width:98%;
    max-width:98%;
    border-collapse:separate;
    border-spacing:0;
    table-layout:fixed; /* CRÍTICO para não estourar */
  }
  .tbl th{
    background:#334155;
    color:#f8fafc;
    font-weight:1000;
    padding:10px 12px;
    text-align:left;
    border-bottom:1px solid #0f172a;
    white-space:nowrap;
  }
  .tbl td{
    padding:10px 12px;
    border-bottom:1px solid #e2e8f0;
    font-weight:900;
    color:#0f172a;
    vertical-align:top;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
  }
  .tbl tbody tr:nth-child(odd) td{background:#f8fafc}
  .tbl tbody tr:hover td{background:#f1f5f9}
  .tbl th.r,.tbl td.r{text-align:right}

  /* Saldos: define larguras e ellipsis */
  #tblSaldos{max-width:100%; overflow:hidden;}
  #tblSaldos .tbl th:first-child,
  #tblSaldos .tbl td:first-child{width:55%;}
  #tblSaldos .tbl th:last-child,
  #tblSaldos .tbl td:last-child{width:43%;}

  /* Cores de valores (força prioridade) */
  .tbl td.money-pos{color:#1d4ed8 !important;} /* azul */
  .tbl td.money-neg{color:#dc2626 !important;} /* vermelho */

  .total-row td{
    background:#cbd5e1 !important;
    border-top:2px solid #94a3b8;
    font-weight:1000;
  }

  /* Badges vencimento */
  .pill{display:inline-block;padding:2px 8px;border-radius:999px;font-weight:1000;font-size:.76rem;border:1px solid transparent}
  .pill.atraso{background:#fee2e2;color:#991b1b;border-color:#fecaca}
  .pill.hoje{background:#fff7ed;color:#7c2d12;border-color:#fed7aa}
  .pill.ok{background:#ecfdf5;color:#065f46;border-color:#86efac}

  /* Ordenação */
  .sortBtn{
    display:inline-flex;align-items:center;justify-content:center;
    width:18px;height:18px;margin-left:6px;
    border-radius:6px;border:1px solid rgba(255,255,255,.25);
    background:rgba(255,255,255,.10);
    cursor:pointer;user-select:none;
  }
  .sortBtn:hover{background:rgba(255,255,255,.18)}
  .sortIcon{font-size:12px;line-height:12px;color:#f8fafc}
</style>

<div class="dash-wrapper">

  <!-- TOPO: cards + área de gráficos -->
  <div class="top-row">

    <!-- CARDS -->
    <aside>
      <div class="kpi-grid">
        <div class="kpi-col">
          <h3 class="kpi-title">Recebimentos</h3>

          <div class="kpi-card rec"><div class="kpi-label">A receber hoje</div><div class="kpi-value green" id="k_rec_hoje">R$ 0,00</div></div>
          <div class="kpi-card rec"><div class="kpi-label">A receber esta semana</div><div class="kpi-value green" id="k_rec_semana">R$ 0,00</div></div>
          <div class="kpi-card rec"><div class="kpi-label">A receber este mês</div><div class="kpi-value green" id="k_rec_mes">R$ 0,00</div></div>

          <div class="kpi-card rec"><div class="kpi-label">Recebidos hoje</div><div class="kpi-value green" id="k_recbd_hoje">R$ 0,00</div></div>
          <div class="kpi-card rec"><div class="kpi-label">Recebidos esta semana</div><div class="kpi-value green" id="k_recbd_semana">R$ 0,00</div></div>
          <div class="kpi-card rec"><div class="kpi-label">Recebidos este mês</div><div class="kpi-value green" id="k_recbd_mes">R$ 0,00</div></div>

          <div class="kpi-card rec">
            <div class="kpi-label">Recebíveis em atraso</div>
            <div class="kpi-value green" id="k_rec_atraso">R$ 0,00</div>
          </div>
        </div>

        <div class="kpi-col">
          <h3 class="kpi-title">Pagamentos</h3>

          <div class="kpi-card pag"><div class="kpi-label pag">A pagar hoje</div><div class="kpi-value red" id="k_pag_hoje">R$ 0,00</div></div>
          <div class="kpi-card pag"><div class="kpi-label pag">A pagar esta semana</div><div class="kpi-value red" id="k_pag_semana">R$ 0,00</div></div>
          <div class="kpi-card pag"><div class="kpi-label pag">A pagar este mês</div><div class="kpi-value red" id="k_pag_mes">R$ 0,00</div></div>

          <div class="kpi-card pag"><div class="kpi-label pag">Pagos hoje</div><div class="kpi-value red" id="k_pago_hoje">R$ 0,00</div></div>
          <div class="kpi-card pag"><div class="kpi-label pag">Pagos esta semana</div><div class="kpi-value red" id="k_pago_semana">R$ 0,00</div></div>
          <div class="kpi-card pag"><div class="kpi-label pag">Pagos este mês</div><div class="kpi-value red" id="k_pago_mes">R$ 0,00</div></div>

          <div class="kpi-card pag"><div class="kpi-label pag">A pagar em atraso</div><div class="kpi-value red" id="k_pag_atraso">R$ 0,00</div></div>
        </div>
      </div>
    </aside>

    <!-- GRÁFICOS + SALDOS -->
    <div class="main-content">
      <section class="panel">
        <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center;">
          <h3 class="panel-title">Evolução mensal</h3>
          <!-- <div class="muted">Desktop: linha | Mobile: barras</div> -->
        </div>
        <div class="chart-box"><canvas id="chartEvo"></canvas></div>
        <div id="chartErr" class="muted" style="margin-top:8px;display:none;"></div>
      </section>

      <div class="mid-row">
        <section class="panel">
          <h3 class="panel-title">Despesas por grupo (mês atual)</h3>
          <div class="chart-box-small"><canvas id="chartPie"></canvas></div>
        </section>

        <section class="panel" id="panelSaldos">
          <h3 class="panel-title">Saldos atuais</h3>
          <div class="tbl-wrap" id="tblSaldos"></div>
        </section>
      </div>
    </div>
  </div>

  <!-- FULL WIDTH: Próximos recebimentos/pagamentos (agora começa na esquerda da página) -->
  <div class="bottom-row">
    <section class="panel">
      <h3 class="panel-title">Próximos recebimentos</h3>
      <div class="tbl-wrap" id="tblReceber"></div>
    </section>

    <section class="panel">
      <h3 class="panel-title">Próximos pagamentos</h3>
      <div class="tbl-wrap" id="tblPagar"></div>
    </section>
  </div>

</div>

<script src="<?= h(base_url('assets/chartjs/chart.umd.min.js')) ?>"></script>
<script>
(function(){
  function showChartError(msg){
    const el = document.getElementById('chartErr');
    if (!el) return;
    el.style.display = '';
    el.textContent = msg;
  }

  function fmtBRL(v){
    return Number(v||0).toLocaleString('pt-BR',{style:'currency',currency:'BRL'});
  }

  function monthLabelPtBr(label){
    const map = {Jan:'Jan',Feb:'Fev',Mar:'Mar',Apr:'Abr',May:'Mai',Jun:'Jun',Jul:'Jul',Aug:'Ago',Sep:'Set',Oct:'Out',Nov:'Nov',Dec:'Dez'};
    const parts = String(label||'').split('/');
    if (parts.length !== 2) return label;
    return (map[parts[0]] || parts[0]) + '/' + parts[1];
  }

  function vencToDdMmYy(venc){
    const s = String(venc||'');
    const parts = s.split('/');
    if (parts.length === 3){
      const yy = parts[2].length === 4 ? parts[2].slice(2) : parts[2];
      return parts[0].padStart(2,'0') + '/' + parts[1].padStart(2,'0') + '/' + yy;
    }
    if (parts.length === 2){
      const yy = String(new Date().getFullYear()).slice(2);
      return parts[0].padStart(2,'0') + '/' + parts[1].padStart(2,'0') + '/' + yy;
    }
    return s;
  }

  function setText(id, v){
    const el = document.getElementById(id);
    if (el) el.textContent = fmtBRL(v);
  }

  function applyAtrasoColor(value){
    const el = document.getElementById('k_rec_atraso');
    if (!el) return;
    const v = Number(value||0);
    el.classList.remove('green','red');
    el.classList.add(v > 0 ? 'red' : 'green');
  }

  function pillVenc(venc){
    const s = vencToDdMmYy(venc);
    const parts = String(s||'').split('/');
    if (parts.length < 2) return '<span class="pill ok">OK</span>';

    const now = new Date();
    const yy = parts[2] ? Number('20'+parts[2]) : now.getFullYear();
    const d = new Date(yy, Number(parts[1])-1, Number(parts[0]));
    const today = new Date(); today.setHours(0,0,0,0);
    d.setHours(0,0,0,0);

    if (d.getTime() < today.getTime()) return '<span class="pill atraso">Atraso</span>';
    if (d.getTime() === today.getTime()) return '<span class="pill hoje">Hoje</span>';
    return '<span class="pill ok">Em dia</span>';
  }

  function sortBy(rows, key, dir){
    const mult = dir === 'asc' ? 1 : -1;
    return [...rows].sort((a,b)=>{
      const va = (a?.[key] ?? '');
      const vb = (b?.[key] ?? '');
      if (key === 'valor') return (Number(va)-Number(vb))*mult;
      if (key === 'venc'){
        const pa = String(va).split('/'); const pb = String(vb).split('/');
        const na = (Number(pa[1]||0)*31)+Number(pa[0]||0);
        const nb = (Number(pb[1]||0)*31)+Number(pb[0]||0);
        return (na-nb)*mult;
      }
      return String(va).localeCompare(String(vb), 'pt-BR')*mult;
    });
  }

  function header(label, key, tableId){
    return `${label} <span class="sortBtn" data-sort="${tableId}:${key}" title="Ordenar"><span class="sortIcon">↕</span></span>`;
  }

  const tableState = {};

  function renderSaldos(rows){
    let total = 0;
    let html = '<table class="tbl"><thead><tr><th>Conta</th><th class="r">Saldo</th></tr></thead><tbody>';

    if (!rows || !rows.length){
      html += '<tr><td colspan="2" class="muted">Sem contas cadastradas.</td></tr>';
    } else {
      rows.forEach(r=>{
        const nome = String(r.nome || '');
        const s = Number(r.saldo || 0);
        total += s;
        html += `<tr>
          <td title="${nome}">${nome}</td>
          <td class="r ${s<0?'money-neg':'money-pos'}">${fmtBRL(s)}</td>
        </tr>`;
      });
    }

    const totalCls = total < 0 ? 'money-neg' : 'money-pos';
    html += `<tr class="total-row">
      <td><strong>Total</strong></td>
      <td class="r ${totalCls}"><strong>${fmtBRL(total)}</strong></td>
    </tr>`;
    html += '</tbody></table>';

    document.getElementById('tblSaldos').innerHTML = html;
  }

  function renderCompromissos(elId, rows){
    const headers = [
      {html: header('Venc.', 'venc', elId), align:'l'},
      {html: header('Descrição', 'descricao', elId), align:'l'},
      {html: header('Valor', 'valor', elId), align:'r'},
      {html: '', align:'r'}
    ];

    let html = '<table class="tbl"><thead><tr>';
    headers.forEach(h=>{ html += `<th class="${h.align==='r'?'r':''}">${h.html}</th>`; });
    html += '</tr></thead><tbody>';

    if (!rows || !rows.length){
      html += `<tr><td colspan="4" class="muted">Sem registros.</td></tr>`;
    } else {
      rows.forEach(r=>{
        const venc = vencToDdMmYy(r.venc);
        const desc = String(r.descricao || '');
        html += `<tr>
          <td>${venc}</td>
          <td title="${desc}">${desc}</td>
          <td class="r">${fmtBRL(r.valor)}</td>
          <td class="r">${pillVenc(venc)}</td>
        </tr>`;
      });
    }

    html += '</tbody></table>';
    document.getElementById(elId).innerHTML = html;

    tableState[elId] = tableState[elId] || {rows: [], dir: {venc:'asc', descricao:'asc', valor:'asc'}};
    tableState[elId].rows = rows || [];
  }

  let chartEvo = null;
  let chartPie = null;

  function buildEvoChart(data){
    if (typeof Chart === 'undefined'){
      showChartError('Chart.js não foi carregado.');
      return;
    }

    const isMobile = window.matchMedia('(max-width: 1100px)').matches;
    const type = isMobile ? 'bar' : 'line';

    const canvas = document.getElementById('chartEvo');
    if (!canvas) return;
    const ctx = canvas.getContext('2d');

    if (chartEvo) chartEvo.destroy();

    chartEvo = new Chart(ctx, {
      type,
      data: {
        labels: (data.labels || []).map(monthLabelPtBr),
        datasets: [
          {
            label: 'Receitas',
            data: data.receitas || [],
            borderColor: '#16a34a',
            backgroundColor: type === 'bar' ? 'rgba(22,163,74,.75)' : 'rgba(22,163,74,.12)',
            tension: 0.35,
            fill: type !== 'bar'
          },
          {
            label: 'Despesas',
            data: data.despesas || [],
            borderColor: '#dc2626',
            backgroundColor: type === 'bar' ? 'rgba(220,38,38,.75)' : 'rgba(220,38,38,.10)',
            tension: 0.35,
            fill: type !== 'bar'
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: { duration: 900 },
        plugins: { legend: { display: true } },
        scales: {
          y: { ticks: { callback: (v)=>Number(v).toLocaleString('pt-BR',{style:'currency',currency:'BRL'}) } }
        }
      }
    });
  }

  function buildPie(pie){
    if (typeof Chart === 'undefined') return;

    const canvas = document.getElementById('chartPie');
    if (!canvas) return;
    const ctx = canvas.getContext('2d');

    if (chartPie) chartPie.destroy();

    chartPie = new Chart(ctx, {
      type: 'doughnut',
      data: {
        labels: pie.labels || [],
        datasets: [{
          data: pie.values || [],
          backgroundColor: ['#ef4444','#f97316','#f59e0b','#84cc16','#22c55e','#06b6d4','#3b82f6','#a855f7','#64748b','#0f172a'],
          borderWidth: 0
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: { duration: 900 },
        plugins: {
          legend: { position: 'right', labels: { boxWidth: 12, boxHeight: 12, padding: 12, font: { weight: '700' } } }
        }
      }
    });
  }

  async function load(){
    const r = await fetch('api_dashboard.php');
    const j = await r.json();
    if (!j.success) return;

    setText('k_rec_hoje', j.metrics?.receberHoje);
    setText('k_rec_semana', j.metrics?.receberSemana);
    setText('k_rec_mes', j.metrics?.receberMes);

    setText('k_recbd_hoje', j.metrics?.recebidosHoje);
    setText('k_recbd_semana', j.metrics?.recebidosSemana);
    setText('k_recbd_mes', j.metrics?.recebidosMes);

    setText('k_rec_atraso', j.metrics?.receberAtraso);
    applyAtrasoColor(j.metrics?.receberAtraso);

    setText('k_pag_hoje', j.metrics?.pagarHoje);
    setText('k_pag_semana', j.metrics?.pagarSemana);
    setText('k_pag_mes', j.metrics?.pagarMes);

    setText('k_pago_hoje', j.metrics?.pagosHoje);
    setText('k_pago_semana', j.metrics?.pagosSemana);
    setText('k_pago_mes', j.metrics?.pagosMes);

    setText('k_pag_atraso', j.metrics?.pagarAtraso);

    renderSaldos(j.saldos || []);
    renderCompromissos('tblReceber', j.receber || []);
    renderCompromissos('tblPagar', j.pagar || []);

    buildEvoChart(j.chart || {labels:[],receitas:[],despesas:[]});
    buildPie(j.pie || {labels:[],values:[]});
  }

  document.addEventListener('click', (e)=>{
    const btn = e.target.closest('[data-sort]');
    if (!btn) return;

    const [tableId, key] = btn.getAttribute('data-sort').split(':');
    const st = tableState[tableId];
    if (!st) return;

    st.dir[key] = (st.dir[key] === 'asc') ? 'desc' : 'asc';
    const sorted = sortBy(st.rows || [], key, st.dir[key]);
    renderCompromissos(tableId, sorted);
  });

  let resizeTimer = null;
  window.addEventListener('resize', ()=>{
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(load, 200);
  });

  load();
})();
</script>

<?php
$contentHtml = ob_get_clean();
require __DIR__ . '/../partials/layout.php';