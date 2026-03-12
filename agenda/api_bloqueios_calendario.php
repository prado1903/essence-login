<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_lib.php';

auth_require();

$mes = (string)($_GET['mes'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $mes)) $mes = date('Y-m');

$ini = $mes . '-01';
$fim = date('Y-m-t', strtotime($ini));

$map = []; // 'YYYY-MM-DD' => ['feriado'=>bool,'ferias'=>bool]

// --- FERIADOS ---
$st = pdo()->query("SELECT tipo, dia, mes, dataCompleta FROM feriados WHERE ativo=1");
$feriados = $st->fetchAll(PDO::FETCH_ASSOC);

$ano = (int)substr($mes, 0, 4);
$mesNum = (int)substr($mes, 5, 2);
$daysInMonth = (int)date('t', strtotime($ini));

foreach ($feriados as $f) {
  $tipo = (string)$f['tipo'];

  // FIXO = dataCompleta (vale apenas para o ano selecionado)
  if ($tipo === 'FIXO') {
    $dc = (string)($f['dataCompleta'] ?? '');
    if ($dc !== '' && $dc >= $ini && $dc <= $fim) {
      if (!isset($map[$dc])) $map[$dc] = ['feriado'=>false,'ferias'=>false];
      $map[$dc]['feriado'] = true;
    }
    continue;
  }

  // MOVEL = dia/mes (vale para todos os anos)
  if ($tipo === 'MOVEL') {
    $d = (int)($f['dia'] ?? 0);
    $m = (int)($f['mes'] ?? 0);

    if ($m !== $mesNum) continue;
    if ($d < 1 || $d > $daysInMonth) continue;

    $key = sprintf('%04d-%02d-%02d', $ano, $mesNum, $d);
    if (!isset($map[$key])) $map[$key] = ['feriado'=>false,'ferias'=>false];
    $map[$key]['feriado'] = true;
  }
}

// --- FÉRIAS (intervalo) ---
$st = pdo()->prepare("
  SELECT dataInicio, dataFim
  FROM ferias
  WHERE ativo=1
    AND dataFim >= :ini
    AND dataInicio <= :fim
");
$st->execute([':ini'=>$ini, ':fim'=>$fim]);
$ferias = $st->fetchAll(PDO::FETCH_ASSOC);

foreach ($ferias as $r) {
  $start = (string)$r['dataInicio'];
  $end = (string)$r['dataFim'];

  $cur = ($start < $ini) ? $ini : $start;
  $end2 = ($end > $fim) ? $fim : $end;

  while ($cur <= $end2) {
    if (!isset($map[$cur])) $map[$cur] = ['feriado'=>false,'ferias'=>false];
    $map[$cur]['ferias'] = true;
    $cur = date('Y-m-d', strtotime('+1 day', strtotime($cur)));
  }
}

json_out(['success'=>true,'mes'=>$mes,'map'=>$map]);