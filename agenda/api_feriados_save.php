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
$tipo = strtoupper(trim((string)($_POST['tipo'] ?? '')));
$descricao = trim((string)($_POST['descricao'] ?? ''));

$diaRaw = trim((string)($_POST['dia'] ?? ''));
$mesRaw = trim((string)($_POST['mes'] ?? ''));
$dataCompletaRaw = trim((string)($_POST['dataCompleta'] ?? ''));

if ($descricao === '') json_out(['success'=>false,'message'=>'Descrição é obrigatória.'], 400);
if (!in_array($tipo, ['FIXO','MOVEL'], true)) json_out(['success'=>false,'message'=>'Tipo inválido.'], 400);

function dias_no_mes(int $ano, int $mes): int {
  return (int)date('t', strtotime(sprintf('%04d-%02d-01', $ano, $mes)));
}

$dia = null;
$mes = null;
$dataCompleta = null;

if ($tipo === 'FIXO') {
  // FIXO = dataCompleta (data inteira; vale só para aquele ano)
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataCompletaRaw)) {
    json_out(['success'=>false,'message'=>'Informe uma data completa válida para o feriado fixo.'], 400);
  }
  $dataCompleta = $dataCompletaRaw;
  $dia = null;
  $mes = null;
} else {
  // MOVEL = dia/mes (vale todos os anos)
  $dia = (int)$diaRaw;
  $mes = (int)$mesRaw;

  if ($mes < 1 || $mes > 12) json_out(['success'=>false,'message'=>'Mês inválido.'], 400);
  if ($dia < 1 || $dia > 31) json_out(['success'=>false,'message'=>'Dia inválido.'], 400);

  // valida dia existente no mês (usando ano bissexto para permitir 29/02)
  $max = dias_no_mes(2024, $mes);
  if ($dia > $max) json_out(['success'=>false,'message'=>'A data '.$dia.'/'.$mes.' não existe.'], 400);

  $dataCompleta = null;
}

try {
  if ($id > 0) {
    $st = pdo()->prepare("
      UPDATE feriados
      SET tipo=:t, dia=:d, mes=:m, dataCompleta=:dc, descricao=:desc, ativo=1
      WHERE id=:id
    ");
    $st->execute([
      ':t'=>$tipo, ':d'=>$dia, ':m'=>$mes, ':dc'=>$dataCompleta, ':desc'=>$descricao, ':id'=>$id
    ]);
    json_out(['success'=>true,'message'=>'Feriado atualizado.']);
  } else {
    $st = pdo()->prepare("
      INSERT INTO feriados (tipo, dia, mes, dataCompleta, descricao, ativo)
      VALUES (:t,:d,:m,:dc,:desc,1)
    ");
    $st->execute([
      ':t'=>$tipo, ':d'=>$dia, ':m'=>$mes, ':dc'=>$dataCompleta, ':desc'=>$descricao
    ]);
    json_out(['success'=>true,'message'=>'Feriado criado.']);
  }
} catch (PDOException $e) {
  if ((int)($e->errorInfo[1] ?? 0) === 1062) {
    $msg = ($tipo === 'FIXO')
      ? 'Já existe um feriado fixo cadastrado nessa data.'
      : 'Já existe um feriado móvel cadastrado nesse dia/mês.';
    json_out(['success'=>false,'message'=>$msg], 409);
  }
  json_out(['success'=>false,'message'=>'Falha ao salvar feriado.'], 500);
}