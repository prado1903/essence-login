<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../csrf.php';

auth_require();

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

function fmt_date(?string $date, string $fallback = '-'): string {
  $date = trim((string)$date);
  if ($date === '') return $fallback;
  $ts = strtotime($date);
  if (!$ts) return $fallback;
  return date('d/m/Y', $ts);
}

function sort_link(string $label, string $key, string $currentSort, string $currentDir, array $keep): string {
  $dir = 'asc';
  if ($currentSort === $key && $currentDir === 'asc') $dir = 'desc';

  $qs = array_merge($keep, ['sort' => $key, 'dir' => $dir]);
  $href = 'index.php?' . http_build_query($qs);

  $active = ($currentSort === $key) ? 'sort-active' : '';
  return '<a class="sort-link '.$active.'" href="'.h($href).'">'
    . h($label)
    . ' <span class="sort-icon">▲▼</span></a>';
}

/* Filtros */
$filtroNome   = trim((string)($_GET['nome'] ?? ''));
$filtroResp   = trim((string)($_GET['resp'] ?? ''));
$filtroSexo   = trim((string)($_GET['sexo'] ?? ''));
$filtroStatus = trim((string)($_GET['status'] ?? ''));

/* Sort */
$sort = (string)($_GET['sort'] ?? 'nome');
$dir  = (string)($_GET['dir'] ?? 'asc');
$dir  = ($dir === 'desc') ? 'desc' : 'asc';

$sortMap = [
  'nome'    => 'nomePaciente',
  'sexo'    => 'sexo',
  'nasc'    => 'dataNascimento',
  'contato' => 'telefoneContato',
  'resp'    => 'nomeResponsavelFinanceiro',
  'status'  => 'status',
];
$orderBy = $sortMap[$sort] ?? 'nomePaciente';

/* Preservar filtros na URL dos sorts */
$keep = [];
if ($filtroNome !== '') $keep['nome'] = $filtroNome;
if ($filtroResp !== '') $keep['resp'] = $filtroResp;
if ($filtroSexo !== '') $keep['sexo'] = $filtroSexo;
if ($filtroStatus !== '') $keep['status'] = $filtroStatus;

/* Query */
$sql = "SELECT id, nomePaciente, sexo, dataNascimento, telefoneContato, nomeResponsavelFinanceiro, status
        FROM pacientes WHERE 1=1";
$params = [];

if ($filtroNome !== '') { $sql .= " AND nomePaciente LIKE :nome"; $params[':nome'] = "%{$filtroNome}%"; }
if ($filtroResp !== '') { $sql .= " AND nomeResponsavelFinanceiro LIKE :resp"; $params[':resp'] = "%{$filtroResp}%"; }
if ($filtroSexo !== '') { $sql .= " AND sexo = :sexo"; $params[':sexo'] = $filtroSexo; }
if ($filtroStatus !== '') { $sql .= " AND status = :status"; $params[':status'] = $filtroStatus; }

$sql .= " ORDER BY {$orderBy} " . strtoupper($dir) . ", nomePaciente ASC";

$stmt = pdo()->prepare($sql);
$stmt->execute($params);
$pacientes = $stmt->fetchAll();

$pageTitle = 'Clientes';
$activeKey = 'clientes';

$csrf = csrf_token();

ob_start();
?>

<style>
/* filtros 1 linha (desktop) */
.filters-grid{display:grid;grid-template-columns:2fr 2fr 1fr 1fr;gap:12px;align-items:end}
@media (max-width: 1024px){.filters-grid{grid-template-columns:1fr 1fr}}
@media (max-width: 640px){.filters-grid{grid-template-columns:1fr}}

.filter-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:12px}
.btn-filter{background:#2563eb;color:#fff;border:1px solid rgba(0,0,0,.08)}
.btn-clear{background:#0f172a;color:#fff;border:1px solid rgba(0,0,0,.12)}
.btn-filter:hover,.btn-clear:hover{filter:brightness(0.95)}

/* Botão visualizar mais “forte” */
.btn-view{background:#334155;color:#fff;border:1px solid rgba(0,0,0,.15)}
.btn-view:hover{filter:brightness(0.95)}

/* Botão ativar com contraste */
.btn-activate{background:#15803d;color:#fff;border:1px solid rgba(0,0,0,.18)}
.btn-activate:hover{filter:brightness(0.95)}

/* Botões de ação: mesmo tamanho */
.actions-cell{display:flex;gap:10px;justify-content:flex-end;align-items:center;white-space:nowrap}
.actions-cell .btn{min-width:112px;height:36px;line-height:34px;padding:0 12px;text-align:center;display:inline-flex;align-items:center;justify-content:center}

/* Sort discreto, clicável */
.sort-link{color:inherit;text-decoration:none;display:inline-flex;gap:6px;align-items:center}
.sort-link:hover{text-decoration:underline}
.sort-icon{opacity:.55;font-weight:900;font-size:.85em;letter-spacing:-1px}
.sort-active .sort-icon{opacity:1}

/* Modal base */
.modal-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.55);display:none;align-items:center;justify-content:center;padding:18px;z-index:9999}
.modal-backdrop.open{display:flex}
.modal{width:min(900px,100%);background:#fff;border-radius:14px;padding:16px;box-shadow:0 20px 60px rgba(0,0,0,.35)}
.modal-header{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:10px}
.modal-title{margin:0;font-size:1.1rem;font-weight:900}
.modal-body{max-height:70vh;overflow:auto;padding-right:4px}
.modal-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:12px}

/* Agenda (modal ativar) */
.agenda-day{border:1px dashed #cbd5e1;border-radius:12px;padding:12px;margin:10px 0}
.agenda-day-title{font-weight:900;margin:0 0 10px 0;text-transform:capitalize}
.agenda-times{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;align-items:end}
@media (max-width: 1024px){.agenda-times{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (max-width: 640px){.agenda-times{grid-template-columns:1fr}}
.agenda-hidden{display:none !important}

.field-error{margin-top:6px;color:#dc2626;font-size:.85rem;font-weight:700}

/* Modal inativar com estilo "alerta" */
.modal-alert{border-left:6px solid #dc2626}
.modal-alert p{margin:8px 0}
.alert-box{background:#fff5f5;border:1px solid #fecaca;color:#7f1d1d;border-radius:12px;padding:12px}

@keyframes modalShake{0%{transform:translateX(0)}15%{transform:translateX(-8px)}30%{transform:translateX(8px)}45%{transform:translateX(-6px)}60%{transform:translateX(6px)}75%{transform:translateX(-3px)}90%{transform:translateX(3px)}100%{transform:translateX(0)}}
.modal.shake{animation:modalShake .42s ease-in-out}
.modal.flash{box-shadow:0 0 0 4px rgba(220,38,38,.25),0 20px 60px rgba(0,0,0,.35)}

</style>

<section class="card">
  <div class="page-header">
    <h2 class="title" style="margin:0;">Clientes</h2>
    <a href="criar.php" class="btn btn-primary">+ Novo Cliente</a>
  </div>
</section>

<section class="card">
  <form method="get">
    <div class="filters-grid">
      <div class="form-group">
        <label class="label">Nome</label>
        <input class="input" type="text" name="nome" value="<?= h($filtroNome) ?>">
      </div>

      <div class="form-group">
        <label class="label">Resp. Financeiro</label>
        <input class="input" type="text" name="resp" value="<?= h($filtroResp) ?>">
      </div>

      <div class="form-group">
        <label class="label">Sexo</label>
        <select class="input" name="sexo">
          <option value="">Todos</option>
          <option value="M" <?= $filtroSexo==='M'?'selected':''; ?>>M</option>
          <option value="F" <?= $filtroSexo==='F'?'selected':''; ?>>F</option>
          <option value="Outro" <?= $filtroSexo==='Outro'?'selected':''; ?>>Outro</option>
        </select>
      </div>

      <div class="form-group">
        <label class="label">Status</label>
        <select class="input" name="status">
          <option value="">Todos</option>
          <option value="Ativo" <?= $filtroStatus==='Ativo'?'selected':''; ?>>Ativo</option>
          <option value="Inativo" <?= $filtroStatus==='Inativo'?'selected':''; ?>>Inativo</option>
        </select>
      </div>
    </div>

    <div class="filter-actions">
      <button class="btn btn-filter" type="submit">Filtrar</button>
      <a class="btn btn-clear" href="index.php">Limpar</a>
    </div>
  </form>
</section>

<section class="card">
  <div class="table-container">
    <table class="table">
      <thead>
        <tr>
          <th><?= sort_link('Nome', 'nome', $sort, $dir, $keep) ?></th>
          <th><?= sort_link('Sexo', 'sexo', $sort, $dir, $keep) ?></th>
          <th><?= sort_link('Data Nasc', 'nasc', $sort, $dir, $keep) ?></th>
          <th><?= sort_link('Contato', 'contato', $sort, $dir, $keep) ?></th>
          <th><?= sort_link('Resp. Financ.', 'resp', $sort, $dir, $keep) ?></th>
          <th><?= sort_link('Status', 'status', $sort, $dir, $keep) ?></th>
          <th style="text-align:right;">Ações</th>
        </tr>
      </thead>

      <tbody>
        <?php if (!$pacientes): ?>
          <tr><td colspan="7" style="text-align:center;padding:30px;color:#666;">Nenhum paciente encontrado.</td></tr>
        <?php else: ?>
          <?php foreach ($pacientes as $p): ?>
            <?php
              $pid  = (int)$p['id'];
              $nome = (string)$p['nomePaciente'];
              $st   = (string)($p['status'] ?? '');
              $badge = ($st === 'Ativo') ? 'badge-success' : 'badge-danger';
            ?>
            <tr>
              <td><strong><?= h($nome) ?></strong></td>
              <td><?= h((string)($p['sexo'] ?? '-')) ?></td>
              <td><?= h(fmt_date($p['dataNascimento'] ?? null)) ?></td>
              <td><?= h((string)($p['telefoneContato'] ?? '-')) ?></td>
              <td><?= h((string)($p['nomeResponsavelFinanceiro'] ?? '-')) ?></td>
              <td><span class="badge <?= h($badge) ?>"><?= h($st !== '' ? $st : '-') ?></span></td>

              <td class="actions-cell">
                <a class="btn btn-sm btn-view" href="visualizar.php?id=<?= $pid ?>">Visualizar</a>
                <a class="btn btn-sm btn-warning" href="editar.php?id=<?= $pid ?>">Editar</a>

                <?php if ($st === 'Ativo'): ?>
                  <form method="post" action="inativar.php" class="form-inativar" style="display:inline;">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="id" value="<?= $pid ?>">
                    <button class="btn btn-sm btn-danger"
                            type="button"
                            data-open-inativar
                            data-id="<?= $pid ?>"
                            data-nome="<?= h($nome) ?>">
                      Inativar
                    </button>
                  </form>
                <?php else: ?>
                  <button class="btn btn-sm btn-activate"
                          type="button"
                          data-open-ativar
                          data-id="<?= $pid ?>"
                          data-nome="<?= h($nome) ?>">
                    Ativar
                  </button>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- MODAL ATIVAR -->
<div class="modal-backdrop" id="modalAtivar">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title" id="modalAtivarTitle">Ativar cliente</h3>
      <button type="button" class="btn btn-secondary" id="modalAtivarClose">Fechar</button>
    </div>

    <form method="post" action="ativar.php" id="formAtivar">
      <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
      <input type="hidden" name="id" id="ativarId" value="0">

      <div class="modal-body">
        <p style="margin-top:0;">Informe os dias e horários (obrigatório para ativar).</p>

        <div class="checkbox-group" id="diasAtivar">
          <?php
            $dias = [
              'seg' => 'segunda',
              'ter' => 'terça',
              'qua' => 'quarta',
              'qui' => 'quinta',
              'sex' => 'sexta',
              'sab' => 'sábado',
              'dom' => 'domingo',
            ];
            foreach ($dias as $k => $lbl):
          ?>
            <label class="checkbox">
              <input type="checkbox" class="dia-toggle" data-dia="<?= h($k) ?>">
              <?= h($lbl) ?>
            </label>
          <?php endforeach; ?>
        </div>

        <div id="agendaAtivarContainer">
          <?php foreach ($dias as $k => $lbl): ?>
            <div class="agenda-day agenda-hidden" data-dia-box="<?= h($k) ?>">
              <p class="agenda-day-title"><?= h($lbl) ?></p>

              <div class="agenda-times" data-dia-times="<?= h($k) ?>"></div>

              <div style="display:flex;gap:10px;align-items:center;margin-top:10px;">
                <button class="btn btn-outline" type="button" data-add-time="<?= h($k) ?>">+ horário</button>
                <button class="btn btn-danger" type="button" data-clear-day="<?= h($k) ?>">Remover dia</button>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <div id="ativarError" class="field-error" style="display:none;"></div>
      </div>

      <div class="modal-actions">
        <button class="btn btn-activate" type="submit">Confirmar ativação</button>
      </div>
    </form>
  </div>
</div>

<!-- MODAL INATIVAR (MODERNO) -->
<div class="modal-backdrop" id="modalInativar">
  <div class="modal modal-alert">
    <div class="modal-header">
      <h3 class="modal-title" id="modalInativarTitle">Inativar cliente</h3>
      <button type="button" class="btn btn-secondary" id="modalInativarClose">Fechar</button>
    </div>

    <div class="modal-body">
      <div class="alert-box">
        <p style="margin-top:0;"><strong>Atenção:</strong> ao inativar, a agenda deste cliente será apagada.</p>
        <p style="margin-bottom:0;">Você pode reativar depois, informando novamente os dias e horários.</p>
      </div>
    </div>

    <div class="modal-actions">
      <button class="btn btn-secondary" type="button" id="modalInativarCancel">Cancelar</button>
      <button class="btn btn-danger" type="button" id="modalInativarConfirm">Inativar agora</button>
    </div>
  </div>
</div>

<script>
(function(){
  /* ===== MODAL ATIVAR ===== */
  const modalAtivar = document.getElementById('modalAtivar');
  const modalAtivarBox = modalAtivar ? modalAtivar.querySelector('.modal') : null;
  const closeAtivar = document.getElementById('modalAtivarClose');
  const titleAtivar = document.getElementById('modalAtivarTitle');
  const idAtivar = document.getElementById('ativarId');
  const errAtivar = document.getElementById('ativarError');
  const formAtivar = document.getElementById('formAtivar');

  /* ===== MODAL INATIVAR ===== */
  const modalInativar = document.getElementById('modalInativar');
  const modalInativarBox = modalInativar ? modalInativar.querySelector('.modal') : null;
  const closeInativar = document.getElementById('modalInativarClose');
  const cancelInativar = document.getElementById('modalInativarCancel');
  const confirmInativar = document.getElementById('modalInativarConfirm');
  const titleInativar = document.getElementById('modalInativarTitle');

  let pendingInativarForm = null;

  /* ===== HELPERS ===== */
  function openBackdrop(backdrop){
    if (backdrop) backdrop.classList.add('open');
  }
  function closeBackdrop(backdrop){
    if (backdrop) backdrop.classList.remove('open');
  }

  function shakeModal(modalBox){
    if (!modalBox) return;
    modalBox.classList.remove('shake','flash');
    void modalBox.offsetWidth; // reflow para reiniciar animação
    modalBox.classList.add('shake','flash');
    setTimeout(() => modalBox.classList.remove('flash'), 900);
  }

  /* ===== ABRIR MODAL ATIVAR ===== */
  function openAtivar(id, nome){
    if (!modalAtivar) return;

    if (titleAtivar) titleAtivar.textContent = 'Ativar cliente: ' + (nome || '');
    if (idAtivar) idAtivar.value = id || 0;

    if (errAtivar){
      errAtivar.style.display = 'none';
      errAtivar.textContent = '';
    }

    // reset checks + caixas
    document.querySelectorAll('#diasAtivar .dia-toggle').forEach(cb => cb.checked = false);

    document.querySelectorAll('#agendaAtivarContainer [data-dia-box]').forEach(box => {
      box.classList.add('agenda-hidden');
      const dia = box.getAttribute('data-dia-box');
      const times = box.querySelector('[data-dia-times="'+dia+'"]');
      if (times) times.innerHTML = '';
    });

    openBackdrop(modalAtivar);
  }

  function closeAtivarModal(){
    closeBackdrop(modalAtivar);
  }

  /* ===== AGENDA (ATIVAR) ===== */
  function addTime(dia){
    const times = document.querySelector('#agendaAtivarContainer [data-dia-times="'+dia+'"]');
    if (!times) return;

    times.insertAdjacentHTML(
      'beforeend',
      '<div class="form-group">' +
        '<label class="label">Horário (início)</label>' +
        '<input class="input" type="time" name="agenda['+dia+'][]" value="">' +
      '</div>'
    );
  }

  function showDay(dia){
    const box = document.querySelector('#agendaAtivarContainer [data-dia-box="'+dia+'"]');
    if (!box) return;

    box.classList.remove('agenda-hidden');
    const times = box.querySelector('[data-dia-times="'+dia+'"]');
    if (times && times.children.length === 0) addTime(dia);
  }

  function hideDay(dia){
    const box = document.querySelector('#agendaAtivarContainer [data-dia-box="'+dia+'"]');
    if (!box) return;

    box.classList.add('agenda-hidden');
    const times = box.querySelector('[data-dia-times="'+dia+'"]');
    if (times) times.innerHTML = '';
  }

  /* ===== ABRIR MODAL INATIVAR ===== */
  function openInativar(formEl, nome){
    pendingInativarForm = formEl || null;
    if (titleInativar) titleInativar.textContent = 'Inativar cliente: ' + (nome || '');
    openBackdrop(modalInativar);
  }

  function closeInativarModal(){
    closeBackdrop(modalInativar);
    pendingInativarForm = null;
  }

  /* ===== LISTENERS: OPEN BUTTONS ===== */
  document.addEventListener('click', (e) => {
    // abrir modal ativar
    const btnAtivar = e.target.closest('[data-open-ativar]');
    if (btnAtivar){
      openAtivar(btnAtivar.getAttribute('data-id'), btnAtivar.getAttribute('data-nome'));
      return;
    }

    // abrir modal inativar
    const btnInativar = e.target.closest('[data-open-inativar]');
    if (btnInativar){
      const formEl = btnInativar.closest('form');
      if (!formEl) return;
      openInativar(formEl, btnInativar.getAttribute('data-nome'));
      return;
    }

    // + horário
    const add = e.target.closest('[data-add-time]');
    if (add){
      addTime(add.getAttribute('data-add-time'));
      return;
    }

    // remover dia
    const clr = e.target.closest('[data-clear-day]');
    if (clr){
      const dia = clr.getAttribute('data-clear-day');
      const cb = document.querySelector('#diasAtivar .dia-toggle[data-dia="'+dia+'"]');
      if (cb) cb.checked = false;
      hideDay(dia);
      return;
    }
  });

  /* ===== LISTENERS: CLOSE BUTTONS ===== */
  if (closeAtivar) closeAtivar.addEventListener('click', closeAtivarModal);
  if (modalAtivar) modalAtivar.addEventListener('click', (e) => { if (e.target === modalAtivar) closeAtivarModal(); });

  if (closeInativar) closeInativar.addEventListener('click', closeInativarModal);
  if (cancelInativar) cancelInativar.addEventListener('click', closeInativarModal);
  if (modalInativar) modalInativar.addEventListener('click', (e) => { if (e.target === modalInativar) closeInativarModal(); });

  /* ===== CHECKBOXES DO ATIVAR ===== */
  document.querySelectorAll('#diasAtivar .dia-toggle').forEach(cb => {
    cb.addEventListener('change', () => {
      const dia = cb.getAttribute('data-dia');
      if (!dia) return;
      if (cb.checked) showDay(dia);
      else hideDay(dia);
    });
  });

  /* ===== SUBMIT: ATIVAR (VALIDAÇÃO + SHAKE) ===== */
  if (formAtivar){
    formAtivar.addEventListener('submit', (e) => {
      if (errAtivar){
        errAtivar.style.display = 'none';
        errAtivar.textContent = '';
      }

      const inputs = formAtivar.querySelectorAll('input[type="time"][name^="agenda["]');
      const filled = Array.from(inputs).some(i => (i.value || '').trim() !== '');

      if (!filled){
        e.preventDefault();
        if (errAtivar){
          errAtivar.textContent = 'Informe pelo menos um dia e um horário para ativar.';
          errAtivar.style.display = 'block';
        }
        shakeModal(modalAtivarBox);
      }
    });
  }

  /* ===== CONFIRMAR INATIVAÇÃO ===== */
  if (confirmInativar){
    confirmInativar.addEventListener('click', () => {
      if (pendingInativarForm) pendingInativarForm.submit();
      closeInativarModal();
    });
  }

  /* ===== ESC FECHA MODAIS ===== */
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;

    if (modalAtivar && modalAtivar.classList.contains('open')) closeAtivarModal();
    if (modalInativar && modalInativar.classList.contains('open')) closeInativarModal();
  });
})();
</script>

<?php
$contentHtml = ob_get_clean();
require __DIR__ . '/../partials/layout.php';