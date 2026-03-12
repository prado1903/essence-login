<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/_lib.php';

auth_require();

$todos = (string)($_GET['todos'] ?? '');
if ($todos === '1') {
  json_out(['slots' => slots_fixos('ambos')]);
}

$periodo = (string)($_GET['periodo'] ?? 'ambos');
if (!in_array($periodo, ['matutino','vespertino','ambos'], true)) $periodo = 'ambos';

json_out(['slots' => slots_fixos($periodo)]);