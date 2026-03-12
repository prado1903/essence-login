<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_lib.php';

auth_require();

if (!csrf_validate($_POST['csrf_token'] ?? null)) {
  json_out(['success'=>false,'message'=>'CSRF inválido.'], 400);
}

$id = (int)($_POST['id'] ?? 0);
$dataInicio = trim((string)($_POST['dataInicio'] ?? ''));
$dataFim = trim((string)($_POST['dataFim'] ?? ''));
$descricao = trim((string)($_POST['descricao'] ?? ''));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataInicio)) json_out(['success'=>false,'message'=>'Data início inválida.'], 400);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataFim)) json_out(['success'=>false,'message'=>'Data fim inválida.'], 400);
if ($dataFim < $dataInicio) json_out(['success'=>false,'message'=>'Data fim não pode ser menor que data início.'], 400);

$descricaoDb = ($descricao === '') ? null : $descricao;

try {
  if ($id > 0) {
    $st = pdo()->prepare("
      UPDATE ferias
      SET dataInicio=:i, dataFim=:f, descricao=:d, ativo=1
      WHERE id=:id
    ");
    $st->execute([':i'=>$dataInicio, ':f'=>$dataFim, ':d'=>$descricaoDb, ':id'=>$id]);
    json_out(['success'=>true,'message'=>'Férias atualizadas.']);
  } else {
    $st = pdo()->prepare("
      INSERT INTO ferias (dataInicio, dataFim, descricao, ativo)
      VALUES (:i,:f,:d,1)
    ");
    $st->execute([':i'=>$dataInicio, ':f'=>$dataFim, ':d'=>$descricaoDb]);
    json_out(['success'=>true,'message'=>'Férias criadas.']);
  }
} catch (PDOException $e) {
  json_out(['success'=>false,'message'=>'Falha ao salvar férias.'], 500);
}