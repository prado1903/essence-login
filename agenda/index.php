<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_lib.php';

auth_require();

$pageTitle = 'Agenda';
$activeKey = 'agenda_diaria';

$date = trim((string)($_GET['date'] ?? ''));
if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
  $date = date('Y-m-d');
}

$view = (string)($_GET['view'] ?? 'day');
if (!in_array($view, ['day','week','month'], true)) $view = 'day';

/**
 * Por padrão, mostrar ambos
 */
$periodo = (string)($_GET['periodo'] ?? 'ambos');
if (!in_array($periodo, ['matutino','vespertino','ambos'], true)) {
  $periodo = 'ambos';
}

$csrf = csrf_token();

ob_start();
?>
<div class="agenda-top-controls" aria-label="Controles da agenda">
  <button class="btn btn-secondary" type="button" id="prevDay">◀</button>
  <input type="date" id="datePick" value="<?= h($date) ?>">
  <button class="btn btn-secondary" type="button" id="todayBtn">Hoje</button>
  <button class="btn btn-secondary" type="button" id="nextDay">▶</button>

  <div class="segment" aria-label="Período">
    <button type="button" data-periodo="matutino" class="<?= $periodo==='matutino'?'active':''; ?>">Matutino</button>
    <button type="button" data-periodo="vespertino" class="<?= $periodo==='vespertino'?'active':''; ?>">Vespertino</button>
    <button type="button" data-periodo="ambos" class="<?= $periodo==='ambos'?'active':''; ?>">Ambos</button>
  </div>
</div>
<?php
$topbarCenterHtml = ob_get_clean();

ob_start();
?>

<style>
  .card{margin-bottom:14px}

  /* Grid com altura FIXA para todas as colunas */
  .scheduler{
    display:grid;
    grid-template-columns:2fr 120px 140px 240px;
    gap:10px;
    align-items:stretch;
  }

  @media(max-width:900px){
    .scheduler{grid-template-columns:1fr}
  }

  select.status{height:36px;border-radius:10px;border:1px solid #cbd5e1;padding:0 10px;width:100%}
  select.input, input.input{height:40px}

  .form-actions{display:grid;grid-template-columns:1fr 1fr;gap:10px}
  .form-actions .btn{height:40px;width:100%}

  /* Altura FIXA para TODAS as colunas do grid */
  .scheduler > .form-group{
    height:88px;
    position:relative;
    display:flex;
    flex-direction:column;
    justify-content:flex-end;
  }

  /* Label padrão */
  .label{display:block;margin-bottom:4px;font-weight:600;font-size:.9rem;color:#334155}

  /* Input do paciente */
  .combo-wrap{position:relative}
  .combo-input{
    width:100%;
    height:40px;
    border-radius:10px;
    border:1px solid #cbd5e1;
    padding:0 40px 0 12px;
    font-size:.95rem;
    background:#fff;
  }
  .combo-input:focus{outline:none;border-color:#3b82f6}

  .combo-arrow{
    position:absolute;
    right:10px;
    top:50%;
    transform:translateY(-50%);
    width:26px;height:26px;
    border-radius:8px;
    border:1px solid #cbd5e1;
    background:#f8fafc;
    display:flex;
    align-items:center;
    justify-content:center;
    cursor:pointer;
    user-select:none;
  }
  .combo-arrow:hover{background:#eef2ff;border-color:#c7d2fe}
  .combo-arrow:active{transform:translateY(-50%) scale(0.98)}

  .combo-dropdown{
    position:absolute;
    top:calc(100% + 4px);
    left:0;
    z-index:50;
    width:100%;
    max-height:260px;
    overflow:auto;
    border-radius:12px;
    border:1px solid #cbd5e1;
    background:#fff;
    box-shadow:0 12px 30px rgba(0,0,0,.12);
    display:none;
  }
  .combo-dropdown.open{display:block}

  .combo-item{
    padding:10px 12px;
    border-bottom:1px solid #e2e8f0;
    cursor:pointer;
  }
  .combo-item:last-child{border-bottom:none}
  .combo-item:hover{background:#f1f5f9}
  .combo-item .nome{font-weight:700;color:#0f172a}
  .combo-item .status{margin-left:6px;font-weight:700;font-size:.78rem;padding:2px 8px;border-radius:999px;border:1px solid transparent}
  .combo-item.ativo .status{background:#ecfdf5;color:#065f46;border-color:#86efac}
  .combo-item.inativo .nome{color:#334155}
  .combo-item.inativo .status{background:#fff7ed;color:#9a3412;border-color:#fdba74}
  .combo-empty{padding:10px 12px;color:#64748b}

  /* Mensagem ABSOLUTA - não afeta altura */
  #msgPreAgendamento{
    position:absolute;
    left:0;
    right:0;
    bottom:0;
    height:18px;
    line-height:18px;
    font-size:.85rem;
    color:#475569;
    font-weight:800;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
  }

  /* Modal */
  .modal-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.55);display:none;align-items:center;justify-content:center;padding:18px;z-index:9999}
  .modal-backdrop.open{display:flex}
  .modal{width:min(640px,100%);background:#fff;border-radius:14px;padding:16px;box-shadow:0 20px 60px rgba(0,0,0,.35)}
  .modal-header{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:10px}
  .modal-title{margin:0;font-size:1.1rem;font-weight:900}
  .modal-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:12px}
  .alert-box{background:#fff7ed;border:1px solid #fed7aa;color:#7c2d12;border-radius:12px;padding:12px}
  .success-box{background:#ecfdf5;border:1px solid #86efac;color:#065f46;border-radius:12px;padding:12px}

    /* 1) Grid: todas as colunas com a mesma altura */
  .scheduler{
    align-items:stretch;
  }

  /* altura única de cada célula (ajuste fino se quiser: 90/94) */
  .scheduler > .form-group{
    height:94px;
    display:flex;
    flex-direction:column;
    justify-content:flex-start;
  }

  /* 2) Linha do controle sempre 40px, sem “dobrar” */
  .control-line{
    height:40px;
    min-height:40px;
    max-height:40px;
    display:flex;
    align-items:stretch;
  }

  /* garante que o combobox NÃO cresça e NÃO vire duas linhas */
  .control-line .combo-wrap{width:100%; height:40px;}
  .control-line .combo-input{
    height:40px !important;
    line-height:40px !important;
    padding-top:0 !important;
    padding-bottom:0 !important;
    white-space:nowrap !important;
    overflow:hidden !important;
    text-overflow:ellipsis !important;
  }

  /* 3) Reserva espaço para a mensagem SEM afetar os outros controles */
  .form-group.paciente-col{
    position:relative;
    padding-bottom:20px; /* espaço da mensagem */
  }

  /* Mensagem no rodapé da célula */
  #msgPreAgendamento{
    position:absolute;
    left:0;
    right:0;
    bottom:0;
    height:20px;
    line-height:20px;
    margin:0;
    font-size:.85rem;
    color:#475569;
    font-weight:800;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
    pointer-events:none;
  }

</style>

<section class="card" id="cardAgendamento">
  <h3 style="margin:0 0 10px 0;">Agendamento</h3>

  <form id="formAgendar">
    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
    <input type="hidden" name="data" id="agData" value="<?= h($date) ?>">
    <input type="hidden" name="idOcorrencia" id="idOcorrencia" value="">

    <div class="scheduler">
      <div class="form-group paciente-col">
        <label class="label">Paciente</label>

        <div class="control-line">
          <div class="combo-wrap">
            <input class="combo-input" type="text" id="pacienteBusca" placeholder="Selecione ou digite para filtrar..." autocomplete="off">
            <div class="combo-arrow" id="pacienteArrow" aria-label="Abrir lista" title="Abrir lista">▼</div>
            <div class="combo-dropdown" id="pacienteDropdown"></div>
          </div>
        </div>

        <input type="hidden" name="idPaciente" id="idPaciente" value="">
        <div id="msgPreAgendamento" style="display:none;"></div>
      </div>

      <div class="form-group">
        <label class="label">Horário</label>
        <div class="control-line">
          <select class="input" name="horaInicio" id="horaInicio">
            <option value="">Selecione...</option>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label class="label">Recorrências</label>
        <div class="control-line">
          <input class="input" type="number" min="0" max="52" name="recorrencias" id="recorrencias" value="0">
        </div>
      </div>

      <div class="form-group">
        <label class="label" style="visibility:hidden">Ações</label>
        <div class="control-line">
          <div class="form-actions">
            <button class="btn btn-primary" type="submit" id="btnSalvarAgendamento">Agendar</button>
            <button class="btn btn-secondary" type="button" id="btnLimpar">Limpar</button>
          </div>
        </div>
      </div>
    </div>
  </form>
</section>

<section class="card" id="viewContainer">
  <div style="color:#64748b;font-weight:800;">Carregando…</div>
</section>

<div class="modal-backdrop" id="modal">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title" id="modalTitle">Aviso</h3>
      <button type="button" class="btn btn-secondary" id="modalClose">Fechar</button>
    </div>
    <div class="modal-body" id="modalBody"></div>
    <div class="modal-actions" id="modalActions"></div>
  </div>
</div>

<script>
(function(){
  const csrf = <?= json_encode($csrf) ?>;

  const datePick = document.getElementById('datePick');
  const agData = document.getElementById('agData');
  const viewContainer = document.getElementById('viewContainer');

  const prevDay = document.getElementById('prevDay');
  const nextDay = document.getElementById('nextDay');
  const todayBtn = document.getElementById('todayBtn');

  const periodBtns = document.querySelectorAll('.segment button[data-periodo]');

  const form = document.getElementById('formAgendar');
  const recInput = document.getElementById('recorrencias');

  const pacienteBusca = document.getElementById('pacienteBusca');
  const pacienteArrow = document.getElementById('pacienteArrow');
  const pacienteDropdown = document.getElementById('pacienteDropdown');
  const idPaciente = document.getElementById('idPaciente');
  const msgPre = document.getElementById('msgPreAgendamento');

  const horaSelect = document.getElementById('horaInicio');
  const idOc = document.getElementById('idOcorrencia');
  const btnSalvar = document.getElementById('btnSalvarAgendamento');
  const btnLimpar = document.getElementById('btnLimpar');

  const modal = document.getElementById('modal');
  const modalTitle = document.getElementById('modalTitle');
  const modalBody = document.getElementById('modalBody');
  const modalActions = document.getElementById('modalActions');
  const modalClose = document.getElementById('modalClose');

  let state = {
    date: datePick ? datePick.value : <?= json_encode($date) ?>,
    view: <?= json_encode($view) ?>,
    periodo: <?= json_encode($periodo) ?>,
  };

  window.agendaState = state;

  let pacientesAll = [];
  let dropdownOpen = false;

  function openModal(title, bodyHtml, actions){
    modalTitle.textContent = title;
    modalBody.innerHTML = bodyHtml || '';
    modalActions.innerHTML = '';
    (actions || []).forEach(a => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = a.className || 'btn btn-secondary';
      b.textContent = a.text || 'OK';
      b.addEventListener('click', () => { if (a.onClick) a.onClick(); });
      modalActions.appendChild(b);
    });
    modal.classList.add('open');
  }
  function closeModal(){ modal.classList.remove('open'); }
  modalClose.addEventListener('click', closeModal);
  modal.addEventListener('click', (e)=>{ if(e.target===modal) closeModal(); });
  document.addEventListener('keydown', (e)=>{ if(e.key==='Escape' && modal.classList.contains('open')) closeModal(); });

  function ymdAdd(dateYmd, days){
    const ts = new Date(dateYmd + 'T00:00:00');
    ts.setDate(ts.getDate() + days);
    const y = ts.getFullYear();
    const m = String(ts.getMonth()+1).padStart(2,'0');
    const d = String(ts.getDate()).padStart(2,'0');
    return y+'-'+m+'-'+d;
  }

  function setDate(newDate){
    state.date = newDate;
    window.agendaState = state;
    if (datePick) datePick.value = newDate;
    agData.value = newDate;
    loadView();
  }

  prevDay.addEventListener('click', ()=> setDate(ymdAdd(state.date, -1)));
  nextDay.addEventListener('click', ()=> setDate(ymdAdd(state.date, +1)));
  todayBtn.addEventListener('click', ()=> setDate(new Date().toISOString().slice(0,10)));
  datePick.addEventListener('change', ()=> setDate(datePick.value));

  periodBtns.forEach(b=>{
    b.addEventListener('click', ()=>{
      periodBtns.forEach(x=>x.classList.remove('active'));
      b.classList.add('active');
      state.periodo = b.dataset.periodo;
      window.agendaState = state;
      loadView();
    });
  });

  function normalizaHora(h){
    if (!h) return '';
    const s = String(h).trim();
    const m = s.match(/^(\d{1,2}):(\d{2})/);
    if (!m) return s;
    return String(m[1]).padStart(2,'0') + ':' + m[2];
  }

  function parseDias(diasStr){
    if (!diasStr) return [];
    const s = String(diasStr).trim();
    try {
      if (s.startsWith('[')) {
        const arr = JSON.parse(s);
        return Array.isArray(arr) ? arr : [];
      }
    } catch (_) {}
    return s.split(',').map(x=>x.trim()).filter(Boolean);
  }

  function diasHumanos(arr){
    const map = {
      seg:'Segunda', ter:'Terça', qua:'Quarta', qui:'Quinta',
      sex:'Sexta', sab:'Sábado', dom:'Domingo',
      '0':'Domingo','1':'Segunda','2':'Terça','3':'Quarta','4':'Quinta','5':'Sexta','6':'Sábado'
    };
    return (arr||[]).map(d=>map[d] || d).join(', ');
  }

  function setPreAgendamento(diasStr, horaStr){
    const diasArr = parseDias(diasStr);
    const diasTxt = diasArr.length ? diasHumanos(diasArr) : '—';
    const horaTxt = horaStr ? normalizaHora(horaStr) : '—';
    msgPre.textContent = 'Pré-agendamento: ' + diasTxt + ' • ' + horaTxt;
    msgPre.style.display = 'block';
  }

  function fillSlots(){
    return fetch('api_slots.php?todos=1')
      .then(r=>r.json())
      .then(j=>{
        horaSelect.innerHTML = '<option value="">Selecione...</option>';
        (j.slots||[]).forEach(h=>{
          const opt = document.createElement('option');
          opt.value = h;
          opt.textContent = h;
          horaSelect.appendChild(opt);
        });
      });
  }

  function loadView(){
    const url = 'api_view.php?view='+encodeURIComponent(state.view)
      +'&date='+encodeURIComponent(state.date)
      +'&periodo='+encodeURIComponent(state.periodo);

    fetch(url)
      .then(r=>r.text())
      .then(html=>{ viewContainer.innerHTML = html; })
      .catch(()=>{ viewContainer.innerHTML = '<div class="alert alert-danger">Erro ao carregar agenda.</div>'; });
  }

  function resetForm(){
    idOc.value = '';
    idPaciente.value = '';
    pacienteBusca.value = '';
    pacienteBusca.disabled = false;
    horaSelect.value = '';
    recInput.value = '0';
    btnSalvar.textContent = 'Agendar';
    msgPre.style.display = 'none';
    msgPre.textContent = '';
    closeDropdown();
  }
  btnLimpar.addEventListener('click', resetForm);

  function openDropdown(){ pacienteDropdown.classList.add('open'); dropdownOpen = true; }
  function closeDropdown(){ pacienteDropdown.classList.remove('open'); dropdownOpen = false; }

  function renderDropdown(lista){
    pacienteDropdown.innerHTML = '';

    if (!lista.length){
      const empty = document.createElement('div');
      empty.className = 'combo-empty';
      empty.textContent = 'Nenhum paciente encontrado';
      pacienteDropdown.appendChild(empty);
      openDropdown();
      return;
    }

    lista.forEach(p=>{
      const item = document.createElement('div');
      const st = String(p.status||'').toLowerCase();
      const isInativo = (st === 'inativo');

      item.className = 'combo-item ' + (isInativo ? 'inativo' : 'ativo');
      item.dataset.id = p.id;
      item.dataset.nome = p.nome || '';
      item.dataset.status = p.status || '';
      item.dataset.dias = p.dias_semana || '';
      item.dataset.hora = p.horario || '';

      const nome = document.createElement('span');
      nome.className = 'nome';
      nome.textContent = p.nome || '';

      const badge = document.createElement('span');
      badge.className = 'status';
      badge.textContent = p.status || '';

      item.appendChild(nome);
      item.appendChild(badge);

      item.addEventListener('click', (e)=>{
        e.stopPropagation();
        idPaciente.value = item.dataset.id || '';
        pacienteBusca.value = item.dataset.nome || '';
        closeDropdown();

        setPreAgendamento(item.dataset.dias || '', item.dataset.hora || '');
      });

      pacienteDropdown.appendChild(item);
    });

    openDropdown();
  }

  function filtrarPacientes(term){
    const q = String(term||'').trim().toLowerCase();
    if (!q) return pacientesAll;
    return pacientesAll.filter(p => String(p.nome||'').toLowerCase().includes(q));
  }

  function carregarPacientes(){
    return fetch('api_pacientes.php?q=')
      .then(r=>r.json())
      .then(j=>{
        pacientesAll = (j && j.success && Array.isArray(j.rows)) ? j.rows : [];
        renderDropdown(pacientesAll);
        closeDropdown();
      });
  }

  pacienteBusca.addEventListener('click', (e)=>{
    e.stopPropagation();
    renderDropdown(filtrarPacientes(pacienteBusca.value));
  });

  pacienteArrow.addEventListener('click', (e)=>{
    e.stopPropagation();
    if (dropdownOpen) closeDropdown();
    else renderDropdown(filtrarPacientes(pacienteBusca.value));
  });

  pacienteBusca.addEventListener('input', ()=>{
    idPaciente.value = '';
    renderDropdown(filtrarPacientes(pacienteBusca.value));
  });

  document.addEventListener('click', ()=> closeDropdown());

  // === EVENTOS NA VIEW DA AGENDA (mantidos) ===

  viewContainer.addEventListener('click', (e)=>{
    const btnQuick = e.target.closest('[data-agendar-hora]');
    if (btnQuick){
      const hr = btnQuick.getAttribute('data-agendar-hora');
      horaSelect.value = hr;
      document.getElementById('cardAgendamento').scrollIntoView({behavior:'smooth', block:'start'});
      return;
    }

    const btnEdit = e.target.closest('[data-edit]');
    if (btnEdit){
      const payload = JSON.parse(btnEdit.getAttribute('data-edit'));
      idOc.value = payload.id;
      idPaciente.value = payload.idPaciente;
      pacienteBusca.value = payload.nomePaciente;
      pacienteBusca.disabled = true;
      horaSelect.value = payload.horaInicio;
      recInput.value = '0';
      btnSalvar.textContent = 'Atualizar';
      document.getElementById('cardAgendamento').scrollIntoView({behavior:'smooth', block:'start'});
      return;
    }

    const btnDel = e.target.closest('[data-del]');
    if (btnDel){
      const id = btnDel.getAttribute('data-del');
      openModal('Excluir agendamento', '<div class="alert-box">Confirma excluir este agendamento?</div>', [
        {text:'Cancelar', className:'btn btn-secondary', onClick: closeModal},
        {text:'Excluir', className:'btn btn-danger', onClick: ()=>{
          fetch('api_excluir.php', {
            method:'POST',
            headers:{'Content-Type':'application/x-www-form-urlencoded'},
            body: new URLSearchParams({csrf_token: csrf, idOcorrencia: id})
          })
          .then(r=>r.json())
          .then(j=>{
            if (!j.success){
              openModal('Atenção', '<div class="alert-box">'+(j.message||'Não foi possível excluir.')+'</div>', [
                {text:'OK', className:'btn btn-secondary', onClick: closeModal}
              ]);
              return;
            }
            closeModal();
            loadView();
          });
        }}
      ]);
      return;
    }
  });

  viewContainer.addEventListener('change', (e)=>{
    const sel = e.target.closest('select[data-status]');
    if (!sel) return;

    const id = sel.getAttribute('data-id');
    const idStatus = sel.value || '';

    fetch('api_status.php', {
      method:'POST',
      headers:{'Content-Type':'application/x-www-form-urlencoded'},
      body: new URLSearchParams({csrf_token: csrf, idOcorrencia: id, idStatus: idStatus})
    })
    .then(r=>r.json())
    .then(j=>{
      if (!j.success){
        openModal('Atenção', '<div class="alert-box">'+(j.message||'Falha ao salvar status.')+'</div>', [
          {text:'OK', className:'btn btn-secondary', onClick: closeModal}
        ]);
        return;
      }
      loadView();
    });
  });

  form.addEventListener('submit', (e)=>{
    e.preventDefault();

    const idP = idPaciente.value;
    if (!idP){
      openModal('Atenção', '<div class="alert-box">Selecione um paciente.</div>', [{text:'OK', className:'btn btn-secondary', onClick: closeModal}]);
      return;
    }

    const semanas = parseInt(recInput.value || '0', 10);

    // Horário selecionado no combobox (será usado no simples e na recorrência)
    const hr = horaSelect.value;

    if (semanas === 0){
      if (!hr){
        openModal('Atenção', '<div class="alert-box">Selecione um horário.</div>', [{text:'OK', className:'btn btn-secondary', onClick: closeModal}]);
        return;
      }

      fetch('api_salvar.php', {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
          csrf_token: csrf,
          idOcorrencia: idOc.value,
          data: state.date,
          horaInicio: hr,
          idPaciente: idP
        })
      })
      .then(r=>r.json())
      .then(j=>{
        if (!j.success){
          openModal('Atenção', '<div class="alert-box">'+(j.message||'Falha ao salvar.')+'</div>', [{text:'OK', className:'btn btn-secondary', onClick: closeModal}]);
          return;
        }
        openModal('Salvo', '<div class="success-box">'+(j.message||'Agendamento salvo com sucesso.')+'</div>', [
          {text:'OK', className:'btn btn-primary', onClick: closeModal}
        ]);
        resetForm();
        loadView();
      });
      return;
    }

    // Recorrência: também exige horário selecionado (porque vamos gravar no horário do combobox)
    if (!hr){
      openModal('Atenção', '<div class="alert-box">Selecione um horário para aplicar na recorrência.</div>', [{text:'OK', className:'btn btn-secondary', onClick: closeModal}]);
      return;
    }

    fetch('api_recorrencia_preview.php', {
      method:'POST',
      headers:{'Content-Type':'application/x-www-form-urlencoded'},
      body: new URLSearchParams({
        csrf_token: csrf,
        idPaciente: idP,
        dataBase: state.date,
        semanas: String(semanas),
        horaInicio: hr, // <<< envia o horário escolhido
        origem: (new URLSearchParams(location.search).get('origem') || 'agenda')
      })
    })
    .then(r=>r.json())
    .then(j=>{
      if (!j.success){
        openModal('Atenção', '<div class="alert-box">'+(j.message||'Não foi possível gerar a prévia.')+'</div>', [{text:'OK', className:'btn btn-secondary', onClick: closeModal}]);
        return;
      }

      if (j.needsConfirm){
        const html = '<div class="alert-box"><strong>Atenção:</strong> ' + (j.confirmMessage || 'Há ocorrências em feriados/férias.') + '</div>';
        openModal('Confirmar recorrência', html, [
          {text:'Cancelar', className:'btn btn-secondary', onClick: closeModal},
          {text:'Confirmar', className:'btn btn-primary', onClick: ()=>{
            closeModal();
            commitRecorrencia(idP, semanas, hr); // passa hr explicitamente
          }}
        ]);
      } else {
        commitRecorrencia(idP, semanas, hr);
      }
    });
  });

  function commitRecorrencia(idP, semanas, hr){
    fetch('api_recorrencia_commit.php', {
      method:'POST',
      headers:{'Content-Type':'application/x-www-form-urlencoded'},
      body: new URLSearchParams({
        csrf_token: csrf,
        idPaciente: idP,
        dataBase: state.date,
        semanas: String(semanas),
        horaInicio: hr, // <<< envia o horário escolhido
        origem: (new URLSearchParams(location.search).get('origem') || 'agenda')
      })
    })
    .then(r=>r.json())
    .then(j=>{
      if (!j.success){
        openModal('Atenção', '<div class="alert-box">'+(j.message||'Falha ao agendar recorrência.')+'</div>', [{text:'OK', className:'btn btn-secondary', onClick: closeModal}]);
        return;
      }

      const lines = [
        'Sessões criadas: <strong>'+j.created+'</strong>',
        'Ignoradas (já existiam): <strong>'+j.existed+'</strong>',
        'Ajustadas por feriado: <strong>'+j.blockHoliday+'</strong>',
        'Ajustadas por férias: <strong>'+j.blockVacation+'</strong>',
      ];
      openModal('Recorrência concluída', '<div class="success-box">'+lines.join('<br>')+'</div>', [
        {text:'OK', className:'btn btn-primary', onClick: closeModal}
      ]);

      resetForm();
      loadView();
    });
  }

    fillSlots().then(()=>{
    carregarPacientes();
    loadView();
  });

})();

</script>

<?php
$contentHtml = ob_get_clean();
require __DIR__ . '/../partials/layout.php';