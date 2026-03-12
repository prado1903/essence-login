<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../agenda/_lib.php'; // se json_out/pdo já estiver aqui; se não, aponte pro seu _lib correto

auth_require();

$action = (string)($_GET['action'] ?? ($_POST['action'] ?? ''));

function require_csrf(): void {
  if (!csrf_validate($_POST['csrf_token'] ?? null)) {
    json_out(['success'=>false,'message'=>'CSRF inválido.'], 400);
  }
}

if ($action === 'list_contas') {
  $st = pdo()->query("SELECT id,nome,tipo,ativo,saldoInicial,dataSaldoInicial FROM contas_financeiras WHERE ativo=1 ORDER BY tipo ASC, nome ASC");
  json_out(['success'=>true,'rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
}

if ($action === 'list_plano') {
  $st = pdo()->query("SELECT id,tipo,grupo,subgrupo FROM plano_contas WHERE ativo=1 ORDER BY tipo ASC, ordem ASC, grupo ASC, subgrupo ASC");
  json_out(['success'=>true,'rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
}

if ($action === 'list_mov') {
  $ini = (string)($_GET['ini'] ?? '');
  $fim = (string)($_GET['fim'] ?? '');

  $where = [];
  $params = [];

  if ($ini !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini)) { $where[] = "m.dataMovimento >= :ini"; $params[':ini'] = $ini; }
  if ($fim !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim)) { $where[] = "m.dataMovimento <= :fim"; $params[':fim'] = $fim; }

  $sql = "
    SELECT m.id, m.dataMovimento, m.tipo, m.descricao, m.valor, m.idContaFinanceira,
           c.nome AS contaNome
    FROM movimentos_financeiros m
    JOIN contas_financeiras c ON c.id = m.idContaFinanceira
  ";
  if ($where) $sql .= " WHERE ".implode(" AND ", $where);
  $sql .= " ORDER BY m.dataMovimento DESC, m.id DESC LIMIT 500";

  $st = pdo()->prepare($sql);
  $st->execute($params);
  json_out(['success'=>true,'rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
}

if ($action === 'save_mov') {
  require_csrf();

  $data = trim((string)($_POST['dataMovimento'] ?? ''));
  $tipo = trim((string)($_POST['tipo'] ?? ''));
  $idConta = (int)($_POST['idContaFinanceira'] ?? 0);
  $idContaDestino = (int)($_POST['idContaDestino'] ?? 0);
  $valor = (float)($_POST['valor'] ?? 0);
  $descricao = trim((string)($_POST['descricao'] ?? ''));
  $idPlano = (string)($_POST['idPlanoConta'] ?? '');
  $idPlano = $idPlano === '' ? null : (int)$idPlano;

  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) json_out(['success'=>false,'message'=>'Data inválida.'], 400);
  if (!in_array($tipo, ['ENTRADA','SAIDA','TRANSFERENCIA','TAXA'], true)) json_out(['success'=>false,'message'=>'Tipo inválido.'], 400);
  if ($idConta <= 0) json_out(['success'=>false,'message'=>'Conta inválida.'], 400);
  if ($valor <= 0) json_out(['success'=>false,'message'=>'Valor inválido.'], 400);
  if ($descricao === '') json_out(['success'=>false,'message'=>'Descrição é obrigatória.'], 400);

  $pdo = pdo();
  $pdo->beginTransaction();

  try {
    if ($tipo === 'TRANSFERENCIA') {
      if ($idContaDestino <= 0 || $idContaDestino === $idConta) {
        throw new RuntimeException('Conta destino inválida.');
      }

      // cria referência de transferência (um id "pai")
      // vamos usar o id do primeiro insert como ref
      $st1 = $pdo->prepare("
        INSERT INTO movimentos_financeiros
          (dataMovimento,tipo,idContaFinanceira,descricao,valor,idPlanoConta,origem)
        VALUES
          (:d,'TRANSFERENCIA',:c,:desc,:v,:pl,'TRANSFERENCIA')
      ");
      $st1->execute([
        ':d'=>$data,
        ':c'=>$idConta,
        ':desc'=>$descricao.' (saída)',
        ':v'=>$valor,
        ':pl'=>$idPlano
      ]);
      $ref = (int)$pdo->lastInsertId();

      $pdo->prepare("UPDATE movimentos_financeiros SET idTransferenciaRef=:r WHERE id=:id")
          ->execute([':r'=>$ref, ':id'=>$ref]);

      $st2 = $pdo->prepare("
        INSERT INTO movimentos_financeiros
          (dataMovimento,tipo,idContaFinanceira,descricao,valor,idPlanoConta,origem,idTransferenciaRef)
        VALUES
          (:d,'TRANSFERENCIA',:c,:desc,:v,:pl,'TRANSFERENCIA',:ref)
      ");
      $st2->execute([
        ':d'=>$data,
        ':c'=>$idContaDestino,
        ':desc'=>$descricao.' (entrada)',
        ':v'=>$valor,
        ':pl'=>$idPlano,
        ':ref'=>$ref
      ]);

      $pdo->commit();
      json_out(['success'=>true,'message'=>'Transferência lançada.']);
    }

    // entrada/saída/taxa = 1 movimento
    $st = $pdo->prepare("
      INSERT INTO movimentos_financeiros
        (dataMovimento,tipo,idContaFinanceira,descricao,valor,idPlanoConta,origem)
      VALUES
        (:d,:t,:c,:desc,:v,:pl,'MANUAL')
    ");
    $st->execute([
      ':d'=>$data,
      ':t'=>$tipo,
      ':c'=>$idConta,
      ':desc'=>$descricao,
      ':v'=>$valor,
      ':pl'=>$idPlano
    ]);

    $pdo->commit();
    json_out(['success'=>true,'message'=>'Movimento lançado.']);
  } catch (Throwable $e) {
    $pdo->rollBack();
    json_out(['success'=>false,'message'=>$e->getMessage()], 400);
  }
}

if ($action === 'delete_mov') {
  require_csrf();
  $id = (int)($_POST['id'] ?? 0);
  if ($id <= 0) json_out(['success'=>false,'message'=>'ID inválido.'], 400);

  $pdo = pdo();
  // se for transferência, excluir os dois registros pelo ref
  $st = $pdo->prepare("SELECT tipo, idTransferenciaRef FROM movimentos_financeiros WHERE id=:id");
  $st->execute([':id'=>$id]);
  $row = $st->fetch(PDO::FETCH_ASSOC);
  if (!$row) json_out(['success'=>false,'message'=>'Registro não encontrado.'], 404);

  $tipo = (string)$row['tipo'];
  $ref = (int)($row['idTransferenciaRef'] ?? 0);

  if ($tipo === 'TRANSFERENCIA' && $ref > 0) {
    $del = $pdo->prepare("DELETE FROM movimentos_financeiros WHERE idTransferenciaRef=:ref");
    $del->execute([':ref'=>$ref]);
    json_out(['success'=>true,'message'=>'Transferência excluída.']);
  }

  $del = $pdo->prepare("DELETE FROM movimentos_financeiros WHERE id=:id");
  $del->execute([':id'=>$id]);

  if ($del->rowCount() !== 1) json_out(['success'=>false,'message'=>'Não foi possível excluir.'], 400);
  json_out(['success'=>true,'message'=>'Movimento excluído.']);
}

json_out(['success'=>false,'message'=>'Ação inválida.'], 400);