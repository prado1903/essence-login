<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../agenda/_lib.php';

auth_require();

$pageTitle = 'Contas (Caixa/Bancos)';
$activeKey = 'fin_contas';
$csrf = csrf_token();

ob_start();
?>
<style>
  .row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
  .grid{display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:12px}
  @media(max-width:1000px){.grid{grid-template-columns:1fr}}
  .simple-table{width:100%;border-collapse:collapse}
  .simple-table th{padding:8px;background:#f8fafc;border-bottom:1px solid #e2e8f0;text-align:left;font-weight:900;color:#475569}
  .simple-table td{padding:8px;border-bottom:1px solid #eef2f7;font-weight:800;color:#0f172a}
  .simple-table tr:hover td{background:#f8fafc}
</style>

<section class="card">
  <form id="formConta">
    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

    <div class="grid">
      <div>
        <label class="label">Nome</label>
        <input class="input" name="nome" id="nome" maxlength="80" required placeholder="Ex.: Caixa, Banco A">
      </div>

      <div>
        <label class="label">Tipo</label>
        <select class="input" name="tipo" id="tipo" required>
          <option value="CAIXA">Caixa</option>
          <option value="BANCO">Banco</option>
        </select>
      </div>

      <div>
        <label class="label">Saldo inicial</label>
        <input class="input" type="number" step="0.01" min="0" name="saldoInicial" id="saldoInicial" value="0.00">
      </div>

      <div style="display:flex;align-items:flex-end;justify-content:flex-end;">
        <button class="btn btn-primary" type="submit">Salvar</button>
      </div>
    </div>
  </form>
</section>

<section class="card">
  <div class="row" style="justify-content:space-between;margin-bottom:10px;">
    <h3 style="margin:0;">Contas cadastradas</h3>
  </div>

  <div id="tblContas"></div>
</section>

<script>
(function(){
  const csrf = <?= json_encode($csrf) ?>;
  const form = document.getElementById('formConta');
  const tbl = document.getElementById('tblContas');

  function money(v){
    return Number(v||0).toLocaleString('pt-BR',{minimumFractionDigits:2, maximumFractionDigits:2});
  }
  function esc(s){
    return String(s||'').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;');
  }

  async function loadTable(){
    const r = await fetch('api_financeiro.php?action=list_contas');
    const j = await r.json();
    const rows = j.rows || [];

    let html = '<table class="simple-table"><thead><tr>'+
      '<th>Nome</th><th>Tipo</th><th style="width:160px;text-align:right;">Saldo inicial</th><th style="width:90px;"></th>'+
    '</tr></thead><tbody>';

    if (!rows.length){
      html += '<tr><td colspan="4" style="color:#64748b;">Nenhuma conta.</td></tr>';
    } else {
      rows.forEach(r=>{
        html += '<tr>'+
          '<td>'+esc(r.nome)+'</td>'+
          '<td>'+esc(r.tipo)+'</td>'+
          '<td style="text-align:right;">'+money(r.saldoInicial)+'</td>'+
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
    fd.append('action','save_conta');
    const r = await fetch('api_financeiro.php', {method:'POST', body: fd});
    const j = await r.json();
    if (!j.success){
      alert(j.message || 'Falha ao salvar.');
      return;
    }
    form.reset();
    document.getElementById('saldoInicial').value = '0.00';
    await loadTable();
  });

  document.body.addEventListener('click', async (e)=>{
    const btn = e.target.closest('[data-del]');
    if (!btn) return;
    if (!confirm('Excluir esta conta?')) return;

    const fd = new FormData();
    fd.append('csrf_token', csrf);
    fd.append('action','delete_conta');
    fd.append('id', btn.getAttribute('data-del'));

    const r = await fetch('api_financeiro.php', {method:'POST', body: fd});
    const j = await r.json();
    if (!j.success){
      alert(j.message || 'Falha ao excluir.');
      return;
    }
    await loadTable();
  });

  loadTable();
})();
</script>

<?php
$contentHtml = ob_get_clean();
require __DIR__ . '/../partials/layout.php';