<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_lib.php';

auth_require();

$view = (string)($_GET['view'] ?? 'day');
$date = (string)($_GET['date'] ?? date('Y-m-d'));
$periodo = (string)($_GET['periodo'] ?? 'ambos');

if (!in_array($view, ['day','week','month'], true)) $view = 'day';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');
if (!in_array($periodo, ['matutino','vespertino','ambos'], true)) $periodo = 'ambos';

if ($view === 'day') {
  $slots = slots_fixos($periodo);

  $feriados = feriados_no_intervalo($date, $date);
  $ferias = ferias_no_intervalo($date, $date);

  $stStatus = pdo()->query("SELECT id, nome, cor FROM agenda_status WHERE ativo=1 ORDER BY ordem, nome");
  $statusList = $stStatus->fetchAll();

  $st = pdo()->prepare("
    SELECT o.id, o.data, o.horaInicio, o.idPaciente, p.nomePaciente, p.status AS statusPaciente,
           o.idStatus, p.telefoneContato
    FROM agenda_ocorrencias o
    JOIN pacientes p ON p.id = o.idPaciente
    WHERE o.data = :d
    ORDER BY o.horaInicio ASC, p.nomePaciente ASC
  ");
  $st->execute([':d'=>$date]);
  $rows = $st->fetchAll();

  // agrupar por hora
  $byHour = [];
  foreach ($rows as $r) {
    $h = substr((string)$r['horaInicio'], 0, 5);
    $byHour[$h][] = $r;
  }

  $isHoliday = is_feriado($date, $feriados);
  $isVacation = is_in_ferias($date, $ferias);

  // Data completa em português
  $diasSemana = ['Domingo','Segunda-feira','Terça-feira','Quarta-feira','Quinta-feira','Sexta-feira','Sábado'];
  $meses = ['','Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];
  $ts = strtotime($date);
  $dataCompleta = date('d', $ts) . ' de ' . $meses[(int)date('n', $ts)] . ' de ' . date('Y', $ts) . ' - ' . $diasSemana[(int)date('w', $ts)];

  // Separar slots por período
  $slotsMatutino = [];
  $slotsVespertino = [];
  foreach ($slots as $hr) {
    $h = (int)substr($hr, 0, 2);
    if ($h < 12) {
      $slotsMatutino[] = $hr;
    } else {
      $slotsVespertino[] = $hr;
    }
  }

  // CSS para layout e zebrado
  // CSS para layout e zebrado
  echo '<style>
    .agenda-date-header {
      text-align: center;
      font-size: 1.3rem;
      font-weight: 900;
      margin-bottom: 20px;
      color: #1e293b;
    }
    .agenda-columns {
      display: flex;
      gap: 20px;
      flex-wrap: wrap;
    }
    .agenda-column {
      flex: 1;
      min-width: 300px;
    }
    .agenda-column h3 {
      margin: 0 0 10px 0;
      font-size: 1.1rem;
      color: #475569;
      border-bottom: 2px solid #e2e8f0;
      padding-bottom: 8px;
    }
    .agenda-table {
      width: 100%;
      border-collapse: collapse;
      margin-bottom: 20px;
    }
    .agenda-table th {
      text-align: left;
      padding: 10px 8px;
      background: #f1f5f9;
      font-weight: 900;
      color: #475569;
      border-bottom: 2px solid #e2e8f0;
    }
    .agenda-table td {
      padding: 10px 8px;
      border-bottom: 1px solid #e2e8f0;
      vertical-align: middle;
    }
    .agenda-table tr.hora-par td {
      background: #f8fafc;
    }
    .agenda-table tr.hora-impar td {
      background: #fff;
    }
    .col-actions {
      white-space: nowrap;
    }
    .hora-cell {
      text-align: center;
      font-weight: 900;
      color: #1e293b;
      background: #f1f5f9 !important;
      border-right: 2px solid #e2e8f0;
    }
    tr.paciente-separador td {
      border-top: 1px dotted #cbd5e1 !important;
    }
    .paciente-nome {
      cursor: pointer !important;
      transition: color 0.15s;
      color: #1e293b !important;
    }
    .paciente-nome:hover {
      color: #2563eb !important;
      text-decoration: underline !important;
    }
    .btn-icon {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 32px;
      height: 32px;
      padding: 0;
      border-radius: 6px;
      border: 1px solid #cbd5e1;
      background: #fff;
      cursor: pointer;
      transition: all 0.15s;
    }
    .btn-icon:hover {
      background: #f1f5f9;
    }
    .btn-icon.btn-edit {
      color: #d97706;
      border-color: #fbbf24;
    }
    .btn-icon.btn-edit:hover {
      background: #fffbeb;
    }
    .btn-icon.btn-delete {
      color: #dc2626;
      border-color: #f87171;
    }
    .btn-icon.btn-delete:hover {
      background: #fef2f2;
    }
    .btn-icon.btn-delete:disabled {
      color: #94a3b8;
      border-color: #e2e8f0;
      cursor: not-allowed;
      background: #f8fafc;
    }
    .btn-icon.btn-schedule {
      color: #2563eb;
      border-color: #60a5fa;
    }
    .btn-icon.btn-schedule:hover {
      background: #eff6ff;
    }
    @media (max-width: 768px) {
      .agenda-columns {
        flex-direction: column;
      }
    }
  </style>';

 /*    // JavaScript para duplo clique
    $baseUrl = base_url('clientes/visualizar.php?id=');

    echo '<script>
    document.addEventListener("DOMContentLoaded", function() {
        var baseUrl = ' . json_encode($baseUrl) . ';
        document.querySelectorAll(".paciente-nome").forEach(function(el) {
        el.addEventListener("dblclick", function() {
            var id = this.getAttribute("data-id-paciente");
            if (id) {
            window.location.href = baseUrl + id;
            }
        });
        });
    });
    </script>'; */

  // Cabeçalho com data completa
  echo '<div class="agenda-date-header">'.h($dataCompleta).'</div>';

  // Badges de feriado/férias
  if ($isHoliday || $isVacation) {
    echo '<div style="display:flex;justify-content:center;gap:10px;margin-bottom:20px;flex-wrap:wrap;">';
    if ($isHoliday) echo '<span class="badge" title="'.h($feriados[$date]).'" style="background:#fff7ed;border:1px solid #fed7aa;color:#7c2d12;">Feriado</span>';
    if ($isVacation) echo '<span class="badge" style="background:#fdf2f8;border:1px solid #fbcfe8;color:#831843;">Férias</span>';
    echo '</div>';
  }

  // Container com duas colunas
  echo '<div class="agenda-columns">';

  // Função para renderizar coluna
  $renderColumn = function($titulo, $slotsCol, $byHour, $statusList, $date) {
    echo '<div class="agenda-column">';
    echo '<h3>'.h($titulo).'</h3>';
    echo '<table class="agenda-table">';
    echo '<thead><tr>';
    echo '<th style="width:80px;">Horário</th>';
    echo '<th>Paciente</th>';
    echo '<th style="width:150px;">Status</th>';
    echo '<th style="width:100px;"></th>';
    echo '</tr></thead>';
    echo '<tbody>';

    $horaIndex = 0;
    foreach ($slotsCol as $hr) {
      $list = $byHour[$hr] ?? [];
      $totalPacientes = count($list);

      // Classe para zebrado (por horário)
      $zebraClass = ($horaIndex % 2 === 0) ? 'hora-par' : 'hora-impar';

      if ($totalPacientes === 0) {
        // Horário livre
        echo '<tr class="'.$zebraClass.'">';
        echo '<td class="hora-cell">'.h($hr).'</td>';
        echo '<td style="color:#94a3b8;">Livre</td>';
        echo '<td></td>';
        echo '<td class="col-actions">';
        echo '<button type="button" class="btn-icon btn-schedule" data-agendar-hora="'.h($hr).'" title="Agendar">';
        echo '<svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';
        echo '</button>';
        echo '</td>';
        echo '</tr>';
        $horaIndex++;
        continue;
      }

      // Renderizar pacientes do horário
      foreach ($list as $idx => $r) {
        $payload = [
          'id' => (int)$r['id'],
          'idPaciente' => (int)$r['idPaciente'],
          'nomePaciente' => (string)$r['nomePaciente'],
          'horaInicio' => $hr,
        ];
        $json = h(json_encode($payload));

        $idStatus = (string)($r['idStatus'] ?? '');
        $canDelete = ($idStatus === '' || $idStatus === '0');

        // Telefone para tooltip
        $telefone = trim((string)($r['telefoneContato'] ?? ''));
        $tooltipTel = $telefone !== '' ? h($telefone) : 'Telefone não cadastrado';

        // Classe para separador pontilhado entre pacientes do mesmo horário
        $separadorClass = ($idx > 0) ? 'paciente-separador' : '';

        echo '<tr class="'.$zebraClass.($separadorClass ? ' '.$separadorClass : '').'">';

        // Horário: mesclar se for o primeiro paciente, vazio nos demais
        if ($idx === 0) {
          echo '<td class="hora-cell" rowspan="'.$totalPacientes.'">'.h($hr).'</td>';
        }

        echo '<td>';
        echo '<strong class="paciente-nome" data-id-paciente="'.(int)$r['idPaciente'].'" title="'.h($tooltipTel).'">'.h((string)$r['nomePaciente']).'</strong> ';
        $sp = (string)($r['statusPaciente'] ?? '');
        if ($sp !== '') {
          $cls = ($sp === 'Ativo') ? 'badge-ativo' : 'badge-inativo';
          echo ' <span class="badge '.$cls.'">'.h($sp).'</span>';
        }
        echo '</td>';

        echo '<td>';
        echo '<select class="status" data-status="1" data-id="'.(int)$r['id'].'">';
        echo '<option value="">Selecione...</option>';
        foreach ($statusList as $s) {
          $sid = (int)$s['id'];
          $selected = ((string)$sid === $idStatus) ? 'selected' : '';
          echo '<option value="'.$sid.'" '.$selected.'>'.h((string)$s['nome']).'</option>';
        }
        echo '</select>';
        echo '</td>';

        echo '<td class="col-actions">';
        
        // Botão Agendar (só na primeira linha do horário)
        if ($idx === 0) {
          echo '<button type="button" class="btn-icon btn-schedule" data-agendar-hora="'.h($hr).'" title="Agendar">';
          echo '<svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';
          echo '</button> ';
        }

        // Botão Editar (lápis)
        echo '<button type="button" class="btn-icon btn-edit" data-edit="'.$json.'" title="Editar">';
        echo '<svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>';
        echo '</button> ';

        // Botão Excluir (lixeira)
        if ($canDelete) {
          echo '<button type="button" class="btn-icon btn-delete" data-del="'.(int)$r['id'].'" title="Excluir">';
          echo '<svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';
          echo '</button>';
        } else {
          echo '<button type="button" class="btn-icon btn-delete" disabled title="Não é possível excluir após preencher o status.">';
          echo '<svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';
          echo '</button>';
        }

        echo '</td>';
        echo '</tr>';
      }

      $horaIndex++;
    }

    echo '</tbody>';
    echo '</table>';
    echo '</div>';
  };

  // Renderizar Matutino
  if (!empty($slotsMatutino)) {
    $renderColumn('Matutino', $slotsMatutino, $byHour, $statusList, $date);
  }

  // Renderizar Vespertino
  if (!empty($slotsVespertino)) {
    $renderColumn('Vespertino', $slotsVespertino, $byHour, $statusList, $date);
  }

  echo '</div>'; // .agenda-columns
  exit;
}
if ($view === 'week') {
  // Semana (seg-dom) da data
  $ts = strtotime($date);
  $n = (int)date('N', $ts); // 1..7
  $monday = date('Y-m-d', strtotime('-'.($n-1).' days', $ts));
  $days = [];
  for ($i=0; $i<7; $i++) $days[] = date('Y-m-d', strtotime("+$i days", strtotime($monday)));

  $start = $days[0];
  $end = $days[6];
  $feriados = feriados_no_intervalo($start, $end);
  $ferias = ferias_no_intervalo($start, $end);

  $slots = slots_fixos('ambos');

  $st = pdo()->prepare("
    SELECT o.data, o.horaInicio, p.nomePaciente
    FROM agenda_ocorrencias o
    JOIN pacientes p ON p.id = o.idPaciente
    WHERE o.data BETWEEN :ini AND :fim
    ORDER BY o.data, o.horaInicio, p.nomePaciente
  ");
  $st->execute([':ini'=>$start, ':fim'=>$end]);
  $rows = $st->fetchAll();

  $map = []; // [date][hh:mm] => [names]
  foreach ($rows as $r) {
    $d = (string)$r['data'];
    $h = substr((string)$r['horaInicio'], 0, 5);
    $map[$d][$h][] = (string)$r['nomePaciente'];
  }

  $labels = ['seg','ter','qua','qui','sex','sab','dom'];

  echo '<div style="font-weight:900;">Semana de '.h(date('d/m/Y', strtotime($start))).' a '.h(date('d/m/Y', strtotime($end))).'</div>';
  echo '<table class="week-table"><thead><tr><th>Horário</th>';
  foreach ($days as $idx=>$d) {
    $w = $labels[$idx];
    $wk = (in_array($w, ['sab','dom'], true)) ? ' weekend-col' : '';
    $title = date('d/m', strtotime($d)).' ('.$w.')';
    echo '<th class="'.$wk.'">'.h($title).'</th>';
  }
  echo '</tr></thead><tbody>';

  foreach ($slots as $hr) {
    echo '<tr><td><strong>'.h($hr).'</strong></td>';
    foreach ($days as $idx=>$d) {
      $w = $labels[$idx];
      $cls = (in_array($w, ['sab','dom'], true)) ? 'weekend-col' : '';
      if (is_feriado($d, $feriados)) $cls .= ' holiday-cell';
      if (is_in_ferias($d, $ferias)) $cls .= ' vacation-cell';

      $names = $map[$d][$hr] ?? [];
      $txt = $names ? implode('<br>', array_map('h', $names)) : '<span style="color:#94a3b8;">—</span>';

      $tt = '';
      if (is_feriado($d, $feriados)) $tt = ' title="'.h($feriados[$d]).'"';
      echo '<td class="'.trim($cls).'"'.$tt.'>'.$txt.'</td>';
    }
    echo '</tr>';
  }

  echo '</tbody></table>';
  exit;
}

if ($view === 'month') {
  $year = (int)date('Y', strtotime($date));
  $month = (int)date('m', strtotime($date));
  $first = sprintf('%04d-%02d-01', $year, $month);
  $last = date('Y-m-t', strtotime($first));

  $feriados = feriados_no_intervalo($first, $last);
  $ferias = ferias_no_intervalo($first, $last);

  $st = pdo()->prepare("
    SELECT o.data, COUNT(*) AS total
    FROM agenda_ocorrencias o
    WHERE o.data BETWEEN :ini AND :fim
    GROUP BY o.data
  ");
  $st->execute([':ini'=>$first, ':fim'=>$last]);
  $counts = [];
  foreach ($st->fetchAll() as $r) $counts[(string)$r['data']] = (int)$r['total'];

  $firstDow = (int)date('N', strtotime($first)); // 1..7
  $daysInMonth = (int)date('t', strtotime($first));
  $padStart = $firstDow - 1; // 0..6

  echo '<div style="font-weight:900;">'.h(date('m/Y', strtotime($first))).'</div>';
  echo '<div class="cal-grid">';
  $weekLabels = ['Seg','Ter','Qua','Qui','Sex','Sáb','Dom'];
  foreach ($weekLabels as $wl) {
    echo '<div style="font-weight:900;color:#64748b;padding:0 4px;">'.h($wl).'</div>';
  }

  for ($i=0; $i<$padStart; $i++) echo '<div></div>';

  for ($day=1; $day<=$daysInMonth; $day++) {
    $d = sprintf('%04d-%02d-%02d', $year, $month, $day);
    $dow = (int)date('N', strtotime($d));
    $isWeekend = ($dow >= 6);

    $cls = 'cal-cell';
    if ($isWeekend) $cls .= ' weekend';
    if (is_feriado($d, $feriados)) $cls .= ' holiday';
    if (is_in_ferias($d, $ferias)) $cls .= ' vacation';

    $tt = '';
    if (is_feriado($d, $feriados)) $tt = ' title="'.h($feriados[$d]).'"';

    echo '<div class="'.h($cls).'"'.$tt.'>';
    echo '<div class="cal-day">'.(int)$day.'</div>';
    $total = $counts[$d] ?? 0;
    echo '<div class="cal-meta">'.($total ? h($total.' agend.') : '<span style="color:#94a3b8;">0</span>').'</div>';
    echo '</div>';
  }

  echo '</div>';
  exit;
}