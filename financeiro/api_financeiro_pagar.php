<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../agenda/_lib.php'; // ajuste para onde está pdo/json_out no seu projeto

auth_require();

$action = (string)($_GET['action'] ?? ($_POST['action'] ?? ''));

function require_csrf(): void {
  if (!csrf_validate($_POST['csrf_token'] ?? null)) {
    json_out(['success'=>false,'message'=>'CSRF inválido.'], 400);
  }
}

if ($action === 'list_cp') {
  $status = (string)($_GET['status'] ?? '');

  $where = [];
  $params = [];
  if ($status !== '' && in_array($status, ['ABERTO','PARCIAL','PAGO','CANCELADO'], true)) {
    $where[] = "status = :st";
    $params[':st'] = $status;
  }

  $sql = "SELECT id, descricao, dataEmissao, dataVencimento, valorOriginal, saldoDevedor, status
          FROM contas_pagar";
  if ($where) $sql .= " WHERE ".implode(" AND ", $where);
  $sql .= " ORDER BY dataVencimento ASC, id DESC LIMIT 500";

  $st = pdo()->prepare($sql);
  $st->execute($params);
  json_out(['success'=>true,'rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
}

if ($action === 'save_cp') {
  require_csrf();

  $idPlano = (int)($_POST['idPlanoConta'] ?? 0);
  $descricao = trim((string)($_POST['descricao'] ?? ''));
  $dataEmissao = trim((string)($_POST['dataEmissao'] ?? ''));
  $dataVenc = trim((string)($_POST['dataVencimento'] ?? ''));
  $valor = (float)($_POST['valorOriginal'] ?? 0);

  if ($idPlano <= 0) json_out(['success'=>false,'message'=>'Categoria inválida.'], 400);
  if ($descricao === '') json_out(['success'=>false,'message'=>'Descrição é obrigatória.'], 400);
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataEmissao)) json_out(['success'=>false,'message'=>'Data emissão inválida.'], 400);
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataVenc)) json_out(['success'=>false,'message'=>'Vencimento inválido.'], 400);
  if ($valor <= 0) json_out(['success'=>false,'message'=>'Valor inválido.'], 400);

  $st = pdo()->prepare("
    INSERT INTO contas_pagar (descricao, idPlanoConta, dataEmissao, dataVencimento, valorOriginal, saldoDevedor, status)
    VALUES (:desc,:pl,:de,:dv,:vo,:sd,'ABERTO')
  ");
  $st->execute([
    ':desc'=>$descricao,
    ':pl'=>$idPlano,
    ':de'=>$dataEmissao,
    ':dv'=>$dataVenc,
    ':vo'=>$valor,
    ':sd'=>$valor
  ]);

  json_out(['success'=>true,'message'=>'Título criado.']);
}

if ($action === 'delete_cp') {
  require_csrf();
  $id = (int)($_POST['id'] ?? 0);
  if ($id <= 0) json_out(['success'=>false,'message'=>'ID inválido.'], 400);

  // regra: se já tiver pagamento, não exclui (evita perder histórico)
  $st = pdo()->prepare("SELECT COUNT(*) AS t FROM contas_pagar_pagamentos WHERE idContaPagar=:id");
  $st->execute([':id'=>$id]);
  $t = (int)($st->fetchColumn() ?: 0);
  if ($t > 0) json_out(['success'=>false,'message'=>'Este título já possui pagamentos e não pode ser excluído.'], 400);

  $del = pdo()->prepare("DELETE FROM contas_pagar WHERE id=:id");
  $del->execute([':id'=>$id]);
  if ($del->rowCount() !== 1) json_out(['success'=>false,'message'=>'Não foi possível excluir.'], 400);

  json_out(['success'=>true,'message'=>'Excluído.']);
}

if ($action === 'pay_cp') {
  require_csrf();

  $idContaPagar = (int)($_POST['idContaPagar'] ?? 0);
  $dataPg = trim((string)($_POST['dataPagamento'] ?? ''));
  $valorPago = (float)($_POST['valorPago'] ?? 0);
  $idContaFin = (int)($_POST['idContaFinanceira'] ?? 0);
  $forma = trim((string)($_POST['forma'] ?? 'TRANSFERENCIA'));
  $obs = trim((string)($_POST['observacoes'] ?? ''));

  if ($idContaPagar <= 0) json_out(['success'=>false,'message'=>'Título inválido.'], 400);
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataPg)) json_out(['success'=>false,'message'=>'Data pagamento inválida.'], 400);
  if ($valorPago <= 0) json_out(['success'=>false,'message'=>'Valor pago inválido.'], 400);
  if ($idContaFin <= 0) json_out(['success'=>false,'message'=>'Conta inválida.'], 400);

  $pdo = pdo();
  $pdo->beginTransaction();

  try {
    $st = $pdo->prepare("SELECT id, descricao, idPlanoConta, saldoDevedor, status FROM contas_pagar WHERE id=:id FOR UPDATE");
    $st->execute([':id'=>$idContaPagar]);
    $cp = $st->fetch(PDO::FETCH_ASSOC);
    if (!$cp) throw new RuntimeException('Título não encontrado.');

    $saldo = (float)$cp['saldoDevedor'];
    if ($saldo <= 0 || $cp['status'] === 'PAGO') throw new RuntimeException('Título já está pago.');

    if ($valorPago > $saldo) throw new RuntimeException('Valor pago maior que o saldo devedor.');

    // grava pagamento
    $ins = $pdo->prepare("
      INSERT INTO contas_pagar_pagamentos
        (idContaPagar, dataPagamento, valorPago, idContaFinanceira, forma, observacoes)
      VALUES
        (:id,:d,:v,:c,:f,:o)
    ");
    $ins->execute([
      ':id'=>$idContaPagar,
      ':d'=>$dataPg,
      ':v'=>$valorPago,
      ':c'=>$idContaFin,
      ':f'=>$forma,
      ':o'=>($obs===''?null:$obs)
    ]);

    // atualiza saldo/status
    $novoSaldo = $saldo - $valorPago;
    $novoStatus = ($novoSaldo == 0.0) ? 'PAGO' : 'PARCIAL';

    $up = $pdo->prepare("UPDATE contas_pagar SET saldoDevedor=:sd, status=:st WHERE id=:id");
    $up->execute([':sd'=>$novoSaldo, ':st'=>$novoStatus, ':id'=>$idContaPagar]);

    // gera movimento financeiro (SAIDA)
    $mov = $pdo->prepare("
      INSERT INTO movimentos_financeiros
        (dataMovimento, tipo, idContaFinanceira, descricao, valor, idPlanoConta, origem, idOrigem)
      VALUES
        (:d,'SAIDA',:c,:desc,:v,:pl,'CP',:orig)
    ");
    $mov->execute([
      ':d'=>$dataPg,
      ':c'=>$idContaFin,
      ':desc'=>'Pagamento: '.$cp['descricao'],
      ':v'=>$valorPago,
      ':pl'=>(int)$cp['idPlanoConta'],
      ':orig'=>(int)$idContaPagar
    ]);

    $pdo->commit();
    json_out(['success'=>true,'message'=>'Pagamento registrado.']);
  } catch (Throwable $e) {
    $pdo->rollBack();
    json_out(['success'=>false,'message'=>$e->getMessage()], 400);
  }
}

json_out(['success'=>false,'message'=>'Ação inválida.'], 400);