<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../helpers.php';

auth_require();

$pageTitle = 'Faturamento';
$activeKey = 'fin_faturamento';
$csrf = csrf_token();

$mesAtual = (int)date('m');
$anoAtual = (int)date('Y');

// Se você não adicionou monthName no helpers.php, defina aqui:
if (!function_exists('monthName')) {
  function monthName(int $m): string {
    $meses = [1=>'Janeiro',2=>'Fevereiro',3=>'Março',4=>'Abril',5=>'Maio',6=>'Junho',7=>'Julho',8=>'Agosto',9=>'Setembro',10=>'Outubro',11=>'Novembro',12=>'Dezembro'];
    return $meses[$m] ?? '';
  }
}

ob_start();
?>
<style>
  .row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
  .bar{display:flex;gap:14px;align-items:flex-end;flex-wrap:wrap;margin-bottom:14px}
  .status-badge{padding:2px 8px;border-radius:999px;font-size:.78rem;font-weight:900;border:1px solid transparent;display:inline-block}
  .status-fat{background:#ecfdf5;color:#065f46;border-color:#86efac}
  .status-pend{background:#fff7ed;color:#7c2d12;border-color:#fed7aa}
  .row-fat{opacity:.7;background:#f8fafc}
  .hint{color:#64748b;font-weight:800}
  .simple-table{width:100%;border-collapse:collapse}
  .simple-table th{padding:8px;background:#f8fafc;border-bottom:1px solid #e2e8f0;text-align:left;font-weight:900;color:#475569}
  .simple-table td{padding:8px;border-bottom:1px solid #eef2f7;font-weight:800;color:#0f172a;vertical-align:top}
  .simple-table tr:hover td{background:#f8fafc}

    /* Container das notificações */
    #toast-container {
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 9999;
    }

    /* Estilo base do Toast */
    .toast {
        min-width: 300px;
        margin-bottom: 10px;
        padding: 16px 20px;
        border-radius: 12px;
        color: #fff;
        font-family: 'Inter', sans-serif;
        font-weight: 500;
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        display: flex;
        align-items: center;
        justify-content: space-between;
        animation: slideIn 0.3s ease-out forwards;
        transition: opacity 0.3s ease;
    }

    /* Cores profissionais */
    .toast.success { background-color: #10b981; border-left: 6px solid #059669; }
    .toast.error { background-color: #ef4444; border-left: 6px solid #dc2626; }
    .toast.warning { background-color: #f59e0b; border-left: 6px solid #d97706; }
    .toast.info { background-color: #3b82f6; border-left: 6px solid #2563eb; }

    /* Animação de entrada */
    @keyframes slideIn {
        from { transform: translateX(100%); opacity: 0; }
        to { transform: translateX(0); opacity: 1; }
    }

    /* Botão de fechar */
    .toast-close {
        margin-left: 15px;
        cursor: pointer;
        font-size: 20px;
        line-height: 1;
        opacity: 0.7;
    }
    .toast-close:hover { opacity: 1; }

</style>

<section class="card">
  <div class="bar">
    <div>
      <label class="label">Competência (mês)</label>
      <select class="input" id="fMes" style="width:180px">
        <?php for($i=1;$i<=12;$i++): ?>
          <option value="<?= $i ?>" <?= $i===$mesAtual?'selected':'' ?>><?= monthName($i) ?></option>
        <?php endfor; ?>
      </select>
    </div>

    <div>
      <label class="label">Ano</label>
      <input class="input" type="number" id="fAno" value="<?= $anoAtual ?>" style="width:120px">
    </div>

    <button type="button" class="btn btn-primary" id="btnListar">Listar</button>
  </div>

  <div class="row" id="acaoBox" style="display:none;justify-content:space-between;margin:10px 0;padding:10px;border:1px solid #e2e8f0;border-radius:12px;background:#f8fafc;">
    <div class="hint" id="selInfo"></div>
    <button type="button" class="btn btn-primary" id="btnFaturar" disabled>Faturar selecionados</button>
  </div>

  <div id="tbl"></div>
</section>

<script>
(function(){
  const csrf = <?= json_encode($csrf) ?>;

  const fMes = document.getElementById('fMes');
  const fAno = document.getElementById('fAno');
  const btnListar = document.getElementById('btnListar');
  const btnFaturar = document.getElementById('btnFaturar');
  const tbl = document.getElementById('tbl');
  const acaoBox = document.getElementById('acaoBox');
  const selInfo = document.getElementById('selInfo');

  let rows = [];

  function money(v){
    return Number(v||0).toLocaleString('pt-BR',{minimumFractionDigits:2, maximumFractionDigits:2});
  }
  function esc(s){
    return String(s||'').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;');
  }

  /* =========================
     UI: Toast + Modal (sem libs)
     ========================= */

  function ensureUi(){
    if (document.getElementById('toast-container')) return;

    const style = document.createElement('style');
    style.textContent =
      '#toast-container{position:fixed;top:18px;right:18px;z-index:9999;display:flex;flex-direction:column;gap:10px;max-width:min(420px,calc(100vw - 36px));}' +
      '.toast{display:flex;align-items:flex-start;gap:10px;padding:12px 14px;border-radius:14px;color:#0f172a;background:#fff;border:1px solid #e2e8f0;box-shadow:0 10px 30px rgba(15,23,42,.12);animation:toastIn .18s ease-out;}' +
      '@keyframes toastIn{from{transform:translateY(-6px);opacity:0}to{transform:translateY(0);opacity:1}}' +
      '.toast .i{width:10px;height:10px;border-radius:999px;margin-top:5px;flex:0 0 10px;}' +
      '.toast .t{font-weight:1000;font-size:.95rem;line-height:1.15;margin:0}' +
      '.toast .d{color:#475569;font-weight:800;font-size:.86rem;line-height:1.25;margin-top:3px}' +
      '.toast .x{margin-left:auto;border:0;background:transparent;color:#64748b;cursor:pointer;font-size:18px;line-height:18px;padding:2px 6px;border-radius:10px;}' +
      '.toast .x:hover{background:#f1f5f9;color:#0f172a}' +
      '.toast.success .i{background:#22c55e}' +
      '.toast.error .i{background:#ef4444}' +
      '.toast.warning .i{background:#f59e0b}' +
      '.toast.info .i{background:#3b82f6}' +

      '#confirm-overlay{position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:9998;display:none;align-items:center;justify-content:center;padding:18px;}' +
      '#confirm-modal{width:min(520px,100%);background:#fff;border:1px solid #e2e8f0;border-radius:16px;box-shadow:0 20px 60px rgba(15,23,42,.25);overflow:hidden;}' +
      '#confirm-modal .hd{padding:14px 16px;border-bottom:1px solid #e2e8f0;display:flex;align-items:center;gap:10px;}' +
      '#confirm-modal .dot{width:10px;height:10px;border-radius:999px;background:#3b82f6;}' +
      '#confirm-modal .ttl{margin:0;font-weight:1000;color:#0f172a;font-size:1.02rem;}' +
      '#confirm-modal .bd{padding:16px;}' +
      '#confirm-modal .msg{margin:0;color:#334155;font-weight:800;line-height:1.35;}' +
      '#confirm-modal .ft{padding:14px 16px;border-top:1px solid #e2e8f0;display:flex;gap:10px;justify-content:flex-end;}' +
      '#confirm-modal .btn{border:1px solid #e2e8f0;background:#fff;color:#0f172a;font-weight:1000;border-radius:12px;padding:10px 12px;cursor:pointer;}' +
      '#confirm-modal .btn:hover{background:#f8fafc}' +
      '#confirm-modal .btn.primary{border-color:#2563eb;background:#2563eb;color:#fff;}' +
      '#confirm-modal .btn.primary:hover{background:#1d4ed8;border-color:#1d4ed8}';

    document.head.appendChild(style);

    const toast = document.createElement('div');
    toast.id = 'toast-container';
    document.body.appendChild(toast);

    const overlay = document.createElement('div');
    overlay.id = 'confirm-overlay';
    overlay.innerHTML =
      '<div id="confirm-modal" role="dialog" aria-modal="true" aria-labelledby="confirm-title">' +
        '<div class="hd"><span class="dot"></span><h3 class="ttl" id="confirm-title">Confirmação</h3></div>' +
        '<div class="bd"><p class="msg" id="confirm-msg"></p></div>' +
        '<div class="ft">' +
          '<button type="button" class="btn" id="confirm-cancel">Cancelar</button>' +
          '<button type="button" class="btn primary" id="confirm-ok">Confirmar</button>' +
        '</div>' +
      '</div>';
    document.body.appendChild(overlay);

    overlay.addEventListener('click', (e)=>{
      if (e.target === overlay) closeConfirm(false);
    });
    document.addEventListener('keydown', (e)=>{
      if (e.key === 'Escape' && overlay.style.display === 'flex') closeConfirm(false);
    });
  }

  const Notify = {
    show(title, desc, type='info', duration=4200){
      ensureUi();
      const container = document.getElementById('toast-container');
      const el = document.createElement('div');
      el.className = 'toast ' + type;

      el.innerHTML =
        '<span class="i"></span>' +
        '<div style="min-width:0;">' +
          '<div class="t">'+esc(title)+'</div>' +
          (desc ? '<div class="d">'+esc(desc)+'</div>' : '') +
        '</div>' +
        '<button class="x" type="button" aria-label="Fechar">×</button>';

      el.querySelector('.x').addEventListener('click', ()=> el.remove());
      container.appendChild(el);

      window.setTimeout(()=>{
        el.style.opacity = '0';
        el.style.transition = 'opacity .22s ease';
        window.setTimeout(()=> el.remove(), 240);
      }, duration);
    },
    success(title, desc){ this.show(title, desc, 'success'); },
    error(title, desc){ this.show(title, desc, 'error', 5200); },
    warning(title, desc){ this.show(title, desc, 'warning'); },
    info(title, desc){ this.show(title, desc, 'info'); },
  };

  let confirmResolver = null;
  function openConfirm(message){
    ensureUi();
    const overlay = document.getElementById('confirm-overlay');
    const msg = document.getElementById('confirm-msg');
    msg.textContent = message;
    overlay.style.display = 'flex';

    document.getElementById('confirm-cancel').focus();

    return new Promise((resolve)=>{
      confirmResolver = resolve;

      document.getElementById('confirm-ok').onclick = ()=> closeConfirm(true);
      document.getElementById('confirm-cancel').onclick = ()=> closeConfirm(false);
    });
  }

  function closeConfirm(result){
    const overlay = document.getElementById('confirm-overlay');
    overlay.style.display = 'none';
    if (confirmResolver){
      confirmResolver(result);
      confirmResolver = null;
    }
  }

  /* =========================
     Lógica original
     ========================= */

  function updateCounters(){
    const checks = Array.from(document.querySelectorAll('.checkItem'));
    const pendentes = checks.filter(c => !c.disabled);
    const selecionados = pendentes.filter(c => c.checked);

    selInfo.textContent = `Selecionados: ${selecionados.length} | Pendentes: ${pendentes.length}`;
    btnFaturar.disabled = selecionados.length === 0;
  }

  function render(){
    if (!rows.length){
      tbl.innerHTML = '<div class="hint" style="padding:14px;">Nenhum atendimento encontrado para esta competência.</div>';
      acaoBox.style.display = 'none';
      return;
    }

    let html = '<table class="simple-table"><thead><tr>'+
      '<th style="width:44px;"><input type="checkbox" id="checkPai" aria-label="Selecionar todos"></th>'+
      '<th>Paciente</th>'+
      '<th style="width:140px;">Sessões</th>'+
      '<th style="width:140px;">Valor sessão</th>'+
      '<th style="width:160px;">Total estimado</th>'+
      '<th style="width:140px;">Status</th>'+
    '</tr></thead><tbody>';

    rows.forEach(r=>{
      const faturado = Number(r.jaFaturado||0) > 0;
      const rowClass = faturado ? ' class="row-fat"' : '';
      const chkAttrs = faturado
        ? 'disabled'
        : `class="checkItem" data-id="${r.idPaciente}"`;

      const badge = faturado
        ? '<span class="status-badge status-fat">Já faturado</span>'
        : '<span class="status-badge status-pend">Pendente</span>';

      html += '<tr'+rowClass+'>'+
        `<td><input type="checkbox" ${chkAttrs}></td>`+
        `<td><div style="font-weight:1000;">${esc(r.nomePaciente)}</div>`+
        `<div class="hint">${esc(r.nomeResponsavel||'')}</div></td>`+
        `<td>${Number(r.totalSessoes)} (${Number(r.sessoesCobraveis)})</td>`+
        `<td>R$ ${money(r.valorSessao)}</td>`+
        `<td><strong>R$ ${money(r.totalValor)}</strong></td>`+
        `<td>${badge}</td>`+
      '</tr>';
    });

    html += '</tbody></table>';
    tbl.innerHTML = html;

    const checkPai = document.getElementById('checkPai');
    checkPai.addEventListener('change', ()=>{
      document.querySelectorAll('.checkItem:not(:disabled)').forEach(c=>{ c.checked = checkPai.checked; });
      updateCounters();
    });

    document.querySelectorAll('.checkItem').forEach(c=>{
      c.addEventListener('change', updateCounters);
    });

    acaoBox.style.display = '';
    updateCounters();
  }

  async function listar(){
    const mes = fMes.value;
    const ano = fAno.value;

    tbl.innerHTML = '<div class="hint" style="padding:14px;">Carregando prévia do faturamento...</div>';
    acaoBox.style.display = 'none';

    const r = await fetch(`api_faturamento.php?action=preview&mes=${encodeURIComponent(mes)}&ano=${encodeURIComponent(ano)}`);
    const j = await r.json();

    if (!j.success){
      tbl.innerHTML = `<div class="hint" style="padding:14px;">${esc(j.message||'Não foi possível carregar os dados agora.')}</div>`;
      Notify.error('Não foi possível listar os atendimentos', j.message || 'Tente novamente em instantes.');
      return;
    }

    rows = j.rows || [];
    render();

    if (!rows.length){
      Notify.info('Nenhum atendimento encontrado', 'A competência selecionada não possui atendimentos faturáveis.');
    } else {
      Notify.success('Prévia carregada', 'Selecione os pacientes pendentes para gerar as faturas.');
    }
  }

  btnListar.addEventListener('click', ()=>{
    listar();
  });

  btnFaturar.addEventListener('click', async ()=>{
    const ids = Array.from(document.querySelectorAll('.checkItem:checked')).map(c=>c.dataset.id);
    if (!ids.length){
      Notify.warning('Nenhum paciente selecionado', 'Selecione ao menos um paciente pendente para faturar.');
      return;
    }

    const ok = await openConfirm(`Confirmar a geração de faturas para ${ids.length} paciente(s)?`);
    if (!ok) return;

    btnFaturar.disabled = true;
    Notify.info('Processando faturamento', 'Gerando faturas e registrando lançamentos...');

    const fd = new FormData();
    fd.append('csrf_token', csrf);
    fd.append('mes', fMes.value);
    fd.append('ano', fAno.value);
    fd.append('pacientes', JSON.stringify(ids));

    const r = await fetch('api_faturamento.php?action=gerar', {method:'POST', body: fd});
    const j = await r.json();

    if (!j.success){
      btnFaturar.disabled = false;
      Notify.error('Faturamento não concluído', j.message || 'Verifique os dados e tente novamente.');
      return;
    }

    Notify.success('Faturamento concluído', `Faturas criadas: ${j.created ?? 0}. A lista será atualizada.`);
    listar();
  });

  // auto-load
  listar();
})();
</script>

<?php
$contentHtml = ob_get_clean();
require __DIR__ . '/../partials/layout.php';