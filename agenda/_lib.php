<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

// function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

function json_out(array $data, int $code = 200): void {
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($data);
  exit;
}

function diaSemanaKeyFromDate(string $dateYmd): string {
  // PHP: 1=Mon ... 7=Sun
  $n = (int)date('N', strtotime($dateYmd));
  return ['seg','ter','qua','qui','sex','sab','dom'][$n - 1];
}

function slots_fixos(string $periodo = 'ambos'): array {
  // Retorna array de strings "HH:MM"
  $slots = [];

  $addRange = function(string $start, string $end) use (&$slots) {
    $t = strtotime("1970-01-01 $start:00");
    $endTs = strtotime("1970-01-01 $end:00");
    while ($t <= $endTs) {
      $slots[] = date('H:i', $t);
      $t = strtotime('+45 minutes', $t);
    }
  };

  if ($periodo === 'matutino' || $periodo === 'ambos') {
    $addRange('07:30','11:15');
  }
  if ($periodo === 'vespertino' || $periodo === 'ambos') {
    $addRange('13:00','18:15');
  }

  return $slots;
}

function feriados_no_intervalo(string $inicioYmd, string $fimYmd): array {
  // retorna set por Y-m-d => descricao
  $ini = $inicioYmd;
  $fim = $fimYmd;

  $yearIni = (int)date('Y', strtotime($ini));
  $yearFim = (int)date('Y', strtotime($fim));

  $set = [];

  // móveis no intervalo
  $st = pdo()->prepare("SELECT dataCompleta, descricao FROM feriados WHERE ativo=1 AND tipo='MOVEL' AND dataCompleta BETWEEN :ini AND :fim");
  $st->execute([':ini'=>$ini, ':fim'=>$fim]);
  foreach ($st->fetchAll() as $r) {
    $set[(string)$r['dataCompleta']] = (string)$r['descricao'];
  }

  // fixos: buscar todos e projetar anos do intervalo
  $st = pdo()->query("SELECT dia, mes, descricao FROM feriados WHERE ativo=1 AND tipo='FIXO'");
  $fixos = $st->fetchAll();

  for ($y=$yearIni; $y<=$yearFim; $y++) {
    foreach ($fixos as $f) {
      $d = (int)$f['dia']; $m = (int)$f['mes'];
      if ($d < 1 || $d > 31 || $m < 1 || $m > 12) continue;
      $date = sprintf('%04d-%02d-%02d', $y, $m, $d);
      if ($date >= $ini && $date <= $fim) {
        $set[$date] = (string)$f['descricao'];
      }
    }
  }

  return $set;
}

function ferias_no_intervalo(string $inicioYmd, string $fimYmd): array {
  // retorna lista de intervalos [ini,fim,descricao]
  $st = pdo()->prepare("SELECT dataInicio, dataFim, descricao FROM ferias WHERE ativo=1 AND NOT (dataFim < :ini OR dataInicio > :fim) ORDER BY dataInicio");
  $st->execute([':ini'=>$inicioYmd, ':fim'=>$fimYmd]);
  $out = [];
  foreach ($st->fetchAll() as $r) {
    $out[] = [
      'ini' => (string)$r['dataInicio'],
      'fim' => (string)$r['dataFim'],
      'descricao' => (string)($r['descricao'] ?? ''),
    ];
  }
  return $out;
}

function is_in_ferias(string $dateYmd, array $feriasList): bool {
  foreach ($feriasList as $fx) {
    if ($dateYmd >= $fx['ini'] && $dateYmd <= $fx['fim']) return true;
  }
  return false;
}

function is_feriado(string $dateYmd, array $feriadosSet): bool {
  return array_key_exists($dateYmd, $feriadosSet);
}

function next_same_weekday_after(string $afterDateYmd, string $weekdayKey): string {
  $map = ['seg'=>1,'ter'=>2,'qua'=>3,'qui'=>4,'sex'=>5,'sab'=>6,'dom'=>7];
  $target = $map[$weekdayKey] ?? 1;
  $ts = strtotime($afterDateYmd . ' 00:00:00');
  $d = (int)date('N', $ts);
  $delta = $target - $d;
  if ($delta <= 0) $delta += 7;
  return date('Y-m-d', strtotime("+$delta days", $ts));
}

function first_date_on_or_after(string $baseYmd, string $weekdayKey): string {
  $map = ['seg'=>1,'ter'=>2,'qua'=>3,'qui'=>4,'sex'=>5,'sab'=>6,'dom'=>7];
  $target = $map[$weekdayKey] ?? 1;
  $ts = strtotime($baseYmd . ' 00:00:00');
  $d = (int)date('N', $ts);
  $delta = $target - $d;
  if ($delta < 0) $delta += 7;
  return date('Y-m-d', strtotime("+$delta days", $ts));
}