<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../csrf.php';

auth_require();

function only_digits(string $s): string { return preg_replace('/\D+/', '', $s) ?? ''; }
function is_valid_weekday(string $d): bool { return in_array($d, ['seg','ter','qua','qui','sex','sab','dom'], true); }

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) { header('Location: index.php'); exit; }

if (!csrf_validate($_POST['csrf_token'] ?? null)) {
  header('Location: index.php?err=csrf');
  exit;
}

// agenda[seg][]=10:00 ...
$agenda = $_POST['agenda'] ?? [];
if (!is_array($agenda) || empty($agenda)) {
  header('Location: index.php?err=agenda');
  exit;
}

// valida agenda: pelo menos 1 horário válido
$agendaCount = 0;
foreach ($agenda as $dia => $horarios) {
  $dia = (string)$dia;
  if (!is_valid_weekday($dia)) continue;
  if (!is_array($horarios)) continue;

  $validTimesForDay = 0;
  foreach ($horarios as $hora) {
    $hora = trim((string)$hora);
    if ($hora === '') continue;
    if (!preg_match('/^\d{2}:\d{2}$/', $hora)) continue;
    $validTimesForDay++;
    $agendaCount++;
  }
  if ($validTimesForDay === 0) {
    header('Location: index.php?err=agenda');
    exit;
  }
}
if ($agendaCount === 0) {
  header('Location: index.php?err=agenda');
  exit;
}

try {
  pdo()->beginTransaction();

  // ativa paciente
  $st = pdo()->prepare("UPDATE pacientes SET status='Ativo' WHERE id=:id");
  $st->execute([':id' => $id]);

  // limpa agenda antiga (segurança)
  try {
    $del = pdo()->prepare("DELETE FROM paciente_agenda WHERE idPaciente=:id");
    $del->execute([':id' => $id]);
  } catch (Throwable $e) {}

  // insere agenda nova
  $stmtAg = pdo()->prepare("INSERT INTO paciente_agenda (idPaciente, diaSemana, horaInicio) VALUES (?, ?, ?)");
  foreach ($agenda as $dia => $horarios) {
    $dia = (string)$dia;
    if (!is_valid_weekday($dia)) continue;
    if (!is_array($horarios)) continue;

    foreach ($horarios as $hora) {
      $hora = trim((string)$hora);
      if ($hora === '') continue;
      if (!preg_match('/^\d{2}:\d{2}$/', $hora)) continue;
      $stmtAg->execute([$id, $dia, $hora]);
    }
  }

  pdo()->commit();
} catch (Throwable $e) {
  if (pdo()->inTransaction()) pdo()->rollBack();
  header('Location: index.php?err=ativar');
  exit;
}

header('Location: index.php?ok=ativado');
exit;