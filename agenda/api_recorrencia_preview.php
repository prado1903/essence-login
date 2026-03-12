<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_lib.php';

auth_require();

if (!csrf_validate($_POST['csrf_token'] ?? null)) json_out(['success'=>false,'message'=>'CSRF inválido.'], 400);

$idPaciente = (int)($_POST['idPaciente'] ?? 0);
$dataBase = trim((string)($_POST['dataBase'] ?? ''));
$semanas = (int)($_POST['semanas'] ?? 0);
$horaInicio = trim((string)($_POST['horaInicio'] ?? ''));
$origem = (string)($_POST['origem'] ?? 'agenda'); // 'visualizar' ou 'agenda'

if ($idPaciente <= 0) json_out(['success'=>false,'message'=>'Paciente inválido.'], 400);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataBase)) json_out(['success'=>false,'message'=>'Data base inválida.'], 400);
if ($semanas < 1 || $semanas > 52) json_out(['success'=>false,'message'=>'Semanas inválidas.'], 400);
if (!preg_match('/^\d{2}:\d{2}$/', $horaInicio)) json_out(['success'=>false,'message'=>'Selecione um horário válido.'], 400);

// Dias semanais do paciente (não precisamos do horário do cadastro, apenas os dias)
$st = pdo()->prepare("
  SELECT DISTINCT diaSemana
  FROM paciente_agenda
  WHERE idPaciente=:p
  ORDER BY FIELD(diaSemana,'seg','ter','qua','qui','sex','sab','dom')
");
$st->execute([':p'=>$idPaciente]);
$template = $st->fetchAll();
if (!$template) json_out(['success'=>false,'message'=>'Paciente não possui agenda semanal cadastrada.'], 400);

// Preparar feriados/férias numa janela de busca (até semanas+10 por segurança)
$endProbe = date('Y-m-d', strtotime('+'.(($semanas+10)*7).' days', strtotime($dataBase)));
$feriados = feriados_no_intervalo($dataBase, $endProbe);
$ferias = ferias_no_intervalo($dataBase, $endProbe);

$blockedFirst = [];
foreach ($template as $t) {
  $dia = (string)$t['diaSemana'];
  $first = first_date_on_or_after($dataBase, $dia);

  $motivo = '';
  if (is_feriado($first, $feriados)) $motivo = 'feriado';
  if (is_in_ferias($first, $ferias)) $motivo = ($motivo ? $motivo.' e férias' : 'férias');

  if ($motivo !== '') {
    $blockedFirst[] = [
      'diaSemana' => $dia,
      'hora' => $horaInicio,
      'data' => $first,
      'motivo' => $motivo,
    ];
  }
}

if ($blockedFirst) {
  $msg = 'Alguns agendamentos iniciais caem em feriados/férias. ';
  if ($origem === 'visualizar') {
    $msg .= 'Pelo Visualizar, o sistema não agenda nessas datas; ao confirmar, o início será ajustado para a próxima semana disponível (mesmo dia da semana).';
  } else {
    $msg .= 'Ao confirmar, o sistema irá ajustar essas ocorrências para a próxima semana disponível (mesmo dia da semana).';
  }

  json_out([
    'success'=>true,
    'needsConfirm'=>true,
    'confirmMessage'=>$msg
  ]);
}

json_out(['success'=>true,'needsConfirm'=>false]);