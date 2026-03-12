<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_lib.php';

auth_require();

if (!csrf_validate($_POST['csrf_token'] ?? null)) json_out(['success'=>false,'message'=>'CSRF inválido.'], 400);

$idOc = (int)($_POST['idOcorrencia'] ?? 0);
$data = trim((string)($_POST['data'] ?? ''));
$hora = trim((string)($_POST['horaInicio'] ?? ''));
$idPaciente = (int)($_POST['idPaciente'] ?? 0);

if ($idPaciente <= 0) json_out(['success'=>false,'message'=>'Paciente inválido.'], 400);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) json_out(['success'=>false,'message'=>'Data inválida.'], 400);
if (!preg_match('/^\d{2}:\d{2}$/', $hora)) json_out(['success'=>false,'message'=>'Horário inválido.'], 400);

try {
  if ($idOc > 0) {
    // Edição: paciente não muda
    $st = pdo()->prepare("SELECT idPaciente, idStatus FROM agenda_ocorrencias WHERE id=:id");
    $st->execute([':id'=>$idOc]);
    $row = $st->fetch();
    if (!$row) json_out(['success'=>false,'message'=>'Agendamento não encontrado.'], 404);

    if ((int)$row['idPaciente'] !== $idPaciente) json_out(['success'=>false,'message'=>'Paciente não pode ser alterado na edição.'], 400);

    $up = pdo()->prepare("UPDATE agenda_ocorrencias SET data=:d, horaInicio=:h WHERE id=:id");
    $up->execute([':d'=>$data, ':h'=>$hora.':00', ':id'=>$idOc]);
    json_out(['success'=>true,'message'=>'Agendamento atualizado.']);
  } else {
    $ins = pdo()->prepare("INSERT INTO agenda_ocorrencias (data, horaInicio, idPaciente) VALUES (:d,:h,:p)");
    $ins->execute([':d'=>$data, ':h'=>$hora.':00', ':p'=>$idPaciente]);
    json_out(['success'=>true,'message'=>'Agendamento criado.']);
  }
} catch (PDOException $e) {
  // duplicidade
  if ((int)$e->errorInfo[1] === 1062) {
    json_out(['success'=>false,'message'=>'Este paciente já está agendado neste dia e horário.'], 400);
  }
  json_out(['success'=>false,'message'=>'Erro ao salvar.'], 500);
}