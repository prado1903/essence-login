<?php
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_lib.php';

auth_require();
header('Content-Type: application/json; charset=utf-8');

$q = trim((string)($_GET['q'] ?? ''));

try {
  $pdo = pdo();

  $where = '';
  $params = [];
  if ($q !== '') {
    $where = 'WHERE p.nomePaciente LIKE ?';
    $params[] = "%{$q}%";
  }

  $sql = "
    SELECT
      p.id,
      p.nomePaciente,
      p.status,
      MIN(pa.horaInicio) AS horarioAgenda,
      GROUP_CONCAT(
        pa.diaSemana
        ORDER BY FIELD(pa.diaSemana,'seg','ter','qua','qui','sex','sab','dom')
        SEPARATOR ','
      ) AS diasAgenda
    FROM pacientes p
    LEFT JOIN paciente_agenda pa ON pa.idPaciente = p.id
    {$where}
    GROUP BY p.id, p.nomePaciente, p.status
    ORDER BY p.nomePaciente
    LIMIT 1000
  ";

  $st = $pdo->prepare($sql);
  $st->execute($params);

  $rows = [];
  while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
    $diasAgendaStr = trim((string)($r['diasAgenda'] ?? ''));
    $diasArr = [];

    if ($diasAgendaStr !== '') {
      $tmp = array_filter(array_map('trim', explode(',', $diasAgendaStr)));
      $seen = [];
      foreach ($tmp as $d) {
        if (!isset($seen[$d])) {
          $seen[$d] = true;
          $diasArr[] = $d;
        }
      }
    }

    $horario = '';
    if (!empty($r['horarioAgenda'])) {
      $horario = substr((string)$r['horarioAgenda'], 0, 5);
    }

    $rows[] = [
      'id' => (int)$r['id'],
      'nome' => (string)$r['nomePaciente'],
      'status' => (string)($r['status'] ?? ''),
      'dias_semana' => json_encode($diasArr, JSON_UNESCAPED_UNICODE),
      'horario' => $horario,
    ];
  }

  echo json_encode(['success' => true, 'rows' => $rows], JSON_UNESCAPED_UNICODE);
  exit;

} catch (Throwable $e) {
  echo json_encode(['success' => false, 'error' => 'Falha ao buscar pacientes.', 'rows' => []], JSON_UNESCAPED_UNICODE);
  exit;
}