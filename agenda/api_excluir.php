<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_lib.php';

auth_require();

if (!csrf_validate($_POST['csrf_token'] ?? null)) json_out(['success'=>false,'message'=>'CSRF inválido.'], 400);

$idOc = (int)($_POST['idOcorrencia'] ?? 0);
if ($idOc <= 0) json_out(['success'=>false,'message'=>'Registro inválido.'], 400);

$st = pdo()->prepare("SELECT idStatus FROM agenda_ocorrencias WHERE id=:id");
$st->execute([':id'=>$idOc]);
$row = $st->fetch();
if (!$row) json_out(['success'=>false,'message'=>'Agendamento não encontrado.'], 404);

if (!empty($row['idStatus'])) json_out(['success'=>false,'message'=>'Não é possível excluir após preencher o status.'], 400);

pdo()->prepare("DELETE FROM agenda_ocorrencias WHERE id=:id")->execute([':id'=>$idOc]);

json_out(['success'=>true]);