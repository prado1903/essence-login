<?php
declare(strict_types=1);

// Diagnóstico: forçar exibição de erros mesmo se php.ini esconder
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../agenda/_lib.php'; // pdo() e json_out()

auth_require();

$pageTitle = 'Plano de Contas';
$activeKey = 'fin_plano';
$csrf = csrf_token();

// Fallback se seu projeto não tiver helper h()
if (!function_exists('h')) {
  function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
}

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
  .pill{display:inline-block;padding:2px 8px;border-radius:999px;font-weight:900;font-size:.8rem;border:1px solid transparent}
  .pill.r{background:#dcfce7;border-color:#bbf7d0;color:#166534}
  .pill.d{background:#fee2e2;border-color:#fecaca;color:#991b1b}
</style>

<section class="card">
  <form id="formPlano">
    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

    <div class="grid">
      <div>
        <label class="label">Tipo</label>
        <select class="input" name="tipo" id="tipo" required>
          <option value="RECEITA">Receita</option>
          <option value="DESPESA">Despesa</option>
        </select>
      </div>

      <div>
        <label class="label">Grupo</label>
        <input class="input" name="grupo" id="grupo" maxlength="80" required placeholder="Ex.: Administrativo">
      </div>

      <div>
        <label class="label">Subgrupo</label>
        <input class="input" name="subgrupo" id="subgrupo" maxlength="80" required placeholder="Ex.: Aluguel">
      </div>

      <div style="display:flex;align-items:flex-end;justify-content:flex-end;">
        <button class="btn btn-primary" type="submit">Salvar</button>
      </div>
    </div>
  </form>
</section>

<section class="card">
  <div class="row" style="justify-content:space-between;margin-bottom:10px;">
    <h3 style="margin:0;">Categorias cadastradas</h3>
    <input class="input" id="busca" placeholder="Filtrar..." style="max-width:260px;">
  </div>

  <div id="tbl"></div>
</section>

<script>
(function(){
  const csrf = <?= json_encode($csrf) ?>;
  const form = document.getElementById('formPlano');
  const tbl = document.getElementById('tbl');
  const busca = document.getElementById('busca');

  let all = [];

  function esc(s){
    return String(s||'')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;');
  }

  function render(){
    const q = (busca.value||'').toLowerCase().trim();
    const rows = !q ? all : all.filter(r =>
      String(r.tipo||'').toLowerCase().includes(q) ||
      String(r.grupo||'').toLowerCase().includes(q) ||
      String(r.subgrupo||'').toLowerCase().includes(q)
    );

    let html = '<table class="simple-table"><thead><tr>'+
      '<th>Tipo</th><th>Grupo</th><th>Subgrupo</th><th style="width:90px;"></th>'+
    '</tr></thead><tbody>';

    if (!rows.length){
      html += '<tr><td colspan="4" style="color:#64748b;">Nenhum registro.</td></tr>';
    } else {
      rows.forEach(r=>{
        const pill = r.tipo === 'RECEITA' ? 'pill r' : 'pill d';
        html += '<tr>'+
          '<td><span class="'+pill+'">'+esc(r.tipo)+'</span></td>'+
          '<td>'+esc(r.grupo)+'</td>'+
          '<td>'+esc(r.subgrupo)+'</td>'+
          '<td style="text-align:right;"><button type="button" class="btn btn-danger btn-mini" data-del="'+r.id+'">Excluir</button></td>'+
        '</tr>';
      });
    }

    html += '</tbody></table>';
    tbl.innerHTML = html;
  }

  async function load(){
    const r = await fetch('api_plano_contas.php?action=list');
    const j = await r.json();
    all = j.rows || [];
    render();
  }

  form.addEventListener('submit', async (e)=>{
    e.preventDefault();
    const fd = new FormData(form);
    const r = await fetch('api_plano_contas.php?action=save', { method:'POST', body: fd });
    const j = await r.json();
    if (!j.success){
      alert(j.message || 'Falha ao salvar.');
      return;
    }
    form.reset();
    await load();
  });

  document.body.addEventListener('click', async (e)=>{
    const btn = e.target.closest('[data-del]');
    if (!btn) return;
    if (!confirm('Excluir esta categoria?')) return;

    const fd = new FormData();
    fd.append('csrf_token', csrf);
    fd.append('id', btn.getAttribute('data-del'));

    const r = await fetch('api_plano_contas.php?action=delete', { method:'POST', body: fd });
    const j = await r.json();
    if (!j.success){
      alert(j.message || 'Falha ao excluir.');
      return;
    }
    await load();
  });

  busca.addEventListener('input', render);

  load();
})();
</script>

<?php
$contentHtml = ob_get_clean();
require __DIR__ . '/../partials/layout.php';