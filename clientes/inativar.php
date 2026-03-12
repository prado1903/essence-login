<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../csrf.php';

auth_require();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) { header('Location: index.php'); exit; }

if (!csrf_validate($_POST['csrf_token'] ?? null)) {
  header('Location: index.php?err=csrf');
  exit;
}

try {
  pdo()->beginTransaction();

  // Inativa paciente
  $st = pdo()->prepare("UPDATE pacientes SET status = 'Inativo' WHERE id = :id");
  $st->execute([':id' => $id]);

  // Regra: ao inativar, apagar agenda
  try {
    $del = pdo()->prepare("DELETE FROM paciente_agenda WHERE idPaciente = :id");
    $del->execute([':id' => $id]);
  } catch (Throwable $e) {
    // se a tabela ainda não existir em algum ambiente, não quebra
  }

  pdo()->commit();
} catch (Throwable $e) {
  if (pdo()->inTransaction()) pdo()->rollBack();
  header('Location: index.php?err=inativar');
  exit;
}

header('Location: index.php?ok=inativado');
exit;