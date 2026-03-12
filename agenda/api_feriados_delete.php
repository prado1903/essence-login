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
if ($id <= 0) {
  json_out(['success'=>false,'message'=>'ID inválido.'], 400);
}

$st = pdo()->prepare("DELETE FROM feriados WHERE id=:id");
$st->execute([':id'=>$id]);

if ($st->rowCount() !== 1) {
  json_out(['success'=>false,'message'=>'Registro não encontrado para exclusão.'], 404);
}

json_out(['success'=>true,'message'=>'Excluído com sucesso.','deleted'=>1]);