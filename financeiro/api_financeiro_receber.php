<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../agenda/_lib.php';

auth_require();

$action = (string)($_GET['action'] ?? ($_POST['action'] ?? ''));

function require_csrf(): void {
  if (!csrf_validate($_POST['csrf_token'] ?? null)) {
    json_out(['success'=>false,'message'=>'CSRF inválido.'], 400);
  }
}

if ($action === 'list_cr') {
  $status = (string)($_GET['status'] ?? '');

  $where = [];
  $params = [];
  if ($status !== '' && in_array($status, ['ABERTO','PARCIAL','RECEBIDO','CANCELADO'], true)) {
    $where[] = "cr.status = :st";
    $params[':st'] = $status;
  }

  $sql = "
    SELECT
      cr.id, cr.idFatura, cr.dataVencimento, cr.saldoDevedor, cr.status,
      cr.competenciaAno, cr.competenciaMes,
      p.nomePaciente
    FROM contas_receber cr
    JOIN pacientes p ON p.id = cr.idPaciente
  ";
  if ($where) $sql .= " WHERE ".implode(" AND ", $where);
  $sql .= " ORDER BY cr.dataVencimento ASC, cr.id DESC LIMIT 500";

  $st = pdo()->prepare($sql);
  $st->execute($params);
  $rows = $st->fetchAll(PDO::FETCH_ASSOC);

  foreach ($rows as &$r) {
    $mes = (int)$r['competenciaMes'];
    $ano = (int)$r['competenciaAno'];
    $ini = sprintf('%04d-%02d-01', $ano, $mes);
    $r['competenciaTxt'] = date('M/Y', strtotime($ini));
  }

  json_out(['success'=>true,'rows'=>$rows]);
}

if ($action === 'receive_cr') {
  require_csrf();

  $idCR = (int)($_POST['idContaReceber'] ?? 0);
  $dataPg = trim((string)($_POST['dataPagamento'] ?? ''));
  $valorPago = (float)($_POST['valorPago'] ?? 0);
  $idContaFin = (int)($_POST['idContaFinanceira'] ?? 0);
  $forma = trim((string)($_POST['forma'] ?? 'PIX'));
  $obs = trim((string)($_POST['observacoes'] ?? ''));

  if ($idCR <= 0) json_out(['success'=>false,'message'=>'Título inválido.'], 400);
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataPg)) json_out(['success'=>false,'message'=>'Data inválida.'], 400);
  if ($valorPago <= 0) json_out(['success'=>false,'message'=>'Valor inválido.'], 400);
  if ($idContaFin <= 0) json_out(['success'=>false,'message'=>'Conta inválida.'], 400);

  $pdo = pdo();
  $pdo->beginTransaction();

  try {
    $st = $pdo->prepare("SELECT id, idFatura, idPaciente, descricao, saldoDevedor, status FROM contas_receber WHERE id=:id FOR UPDATE");
    $st->execute([':id'=>$idCR]);
    $cr = $st->fetch(PDO::FETCH_ASSOC);
    if (!$cr) throw new RuntimeException('Título não encontrado.');
    if ($cr['status'] === 'RECEBIDO') throw new RuntimeException('Título já recebido.');

    $saldo = (float)$cr['saldoDevedor'];
    if ($valorPago > $saldo) throw new RuntimeException('Valor recebido maior que o saldo devedor.');

    // registra pagamento
    $ins = $pdo->prepare("
      INSERT INTO contas_receber_pagamentos
        (idContaReceber, dataPagamento, valorPago, idContaFinanceira, forma, observacoes)
      VALUES
        (:id,:d,:v,:c,:f,:o)
    ");
    $ins->execute([
      ':id'=>$idCR,
      ':d'=>$dataPg,
      ':v'=>$valorPago,
      ':c'=>$idContaFin,
      ':f'=>$forma,
      ':o'=>($obs===''?null:$obs)
    ]);

    $novoSaldo = $saldo - $valorPago;
    $novoStatus = ($novoSaldo == 0.0) ? 'RECEBIDO' : 'PARCIAL';

    $up = $pdo->prepare("UPDATE contas_receber SET saldoDevedor=:sd, status=:st WHERE id=:id");
    $up->execute([':sd'=>$novoSaldo, ':st'=>$novoStatus, ':id'=>$idCR]);

    // movimento financeiro (ENTRADA)
    $mov = $pdo->prepare("
      INSERT INTO movimentos_financeiros
        (dataMovimento, tipo, idContaFinanceira, descricao, valor, idPlanoConta, origem, idOrigem)
      VALUES
        (:d,'ENTRADA',:c,:desc,:v,NULL,'CR',:orig)
    ");
    $mov->execute([
      ':d'=>$dataPg,
      ':c'=>$idContaFin,
      ':desc'=>'Recebimento: '.$cr['descricao'],
      ':v'=>$valorPago,
      ':orig'=>$idCR
    ]);

    $pdo->commit();
    json_out(['success'=>true,'message'=>'Recebimento registrado.']);
  } catch (Throwable $e) {
    $pdo->rollBack();
    json_out(['success'=>false,'message'=>$e->getMessage()], 400);
  }
}

json_out(['success'=>false,'message'=>'Ação inválida.'], 400);