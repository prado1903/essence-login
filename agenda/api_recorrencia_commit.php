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

// janela de feriados/férias
$endProbe = date('Y-m-d', strtotime('+'.(($semanas+20)*7).' days', strtotime($dataBase)));
$feriados = feriados_no_intervalo($dataBase, $endProbe);
$ferias = ferias_no_intervalo($dataBase, $endProbe);

$created = 0;
$existed = 0;
$blockHoliday = 0;
$blockVacation = 0;

try {
  $ins = pdo()->prepare("INSERT INTO agenda_ocorrencias (data, horaInicio, idPaciente) VALUES (:d,:h,:p)");
  $hora = $horaInicio . ':00';

  foreach ($template as $t) {
    $dia = (string)$t['diaSemana'];

    // primeira data >= base
    $current = first_date_on_or_after($dataBase, $dia);

    $done = 0;
    while ($done < $semanas) {

      if (is_feriado($current, $feriados)) { $blockHoliday++; $current = date('Y-m-d', strtotime('+7 days', strtotime($current))); continue; }
      if (is_in_ferias($current, $ferias)) { $blockVacation++; $current = date('Y-m-d', strtotime('+7 days', strtotime($current))); continue; }

      try {
        $ins->execute([':d'=>$current, ':h'=>$hora, ':p'=>$idPaciente]);
        $created++;
      } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) === 1062) {
          $existed++;
        } else {
          throw $e;
        }
      }

      $done++;
      $current = date('Y-m-d', strtotime('+7 days', strtotime($current)));
    }
  }

  json_out([
    'success'=>true,
    'created'=>$created,
    'existed'=>$existed,
    'blockHoliday'=>$blockHoliday,
    'blockVacation'=>$blockVacation
  ]);
} catch (Throwable $e) {
  json_out(['success'=>false,'message'=>'Erro ao gerar recorrência.'], 500);
}