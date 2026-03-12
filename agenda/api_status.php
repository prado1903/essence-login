<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_lib.php';

auth_require();

if (!csrf_validate($_POST['csrf_token'] ?? null)) json_out(['success'=>false,'message'=>'CSRF inválido.'], 400);

$idOc = (int)($_POST['idOcorrencia'] ?? 0);
$idStatus = trim((string)($_POST['idStatus'] ?? ''));

if ($idOc <= 0) json_out(['success'=>false,'message'=>'Registro inválido.'], 400);

if ($idStatus === '') {
  $up = pdo()->prepare("UPDATE agenda_ocorrencias SET idStatus=NULL WHERE id=:id");
  $up->execute([':id'=>$idOc]);
  json_out(['success'=>true]);
}

$st = pdo()->prepare("SELECT id FROM agenda_status WHERE id=:id AND ativo=1");
$st->execute([':id'=>(int)$idStatus]);
if (!$st->fetch()) {
  // Permitir novos status: se vier um id que não existe, rejeita.
  // Para permitir outros valores, o caminho correto é cadastrar em agenda_status.
  json_out(['success'=>false,'message'=>'Status inválido. Cadastre o novo status antes em Configurações > Status.'], 400);
}

$up = pdo()->prepare("UPDATE agenda_ocorrencias SET idStatus=:s WHERE id=:id");
$up->execute([':s'=>(int)$idStatus, ':id'=>$idOc]);

json_out(['success'=>true]);