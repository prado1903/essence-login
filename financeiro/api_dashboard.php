<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../agenda/_lib.php';

auth_require();

$pdo = pdo();
$hoje = date('Y-m-d');
$mes  = (int)date('m');
$ano  = (int)date('Y');

// --- 1) SALDOS POR CONTA (Real) ---
$st = $pdo->query("SELECT id, nome, saldoInicial FROM contas_financeiras WHERE ativo = 1");
$contas = $st->fetchAll(PDO::FETCH_ASSOC);
$saldos = [];
foreach ($contas as $c) {
    $idC = (int)$c['id'];
    $stM = $pdo->prepare("SELECT tipo, descricao, valor FROM movimentos_financeiros WHERE idContaFinanceira = ?");
    $stM->execute([$idC]);
    $saldo = (float)$c['saldoInicial'];
    foreach ($stM->fetchAll() as $m) {
        $v = (float)$m['valor'];
        if ($m['tipo'] === 'ENTRADA') $saldo += $v;
        else if (in_array($m['tipo'], ['SAIDA','TAXA'])) $saldo -= $v;
        else if ($m['tipo'] === 'TRANSFERENCIA') {
            if (stripos($m['descricao'], '(saída)') !== false) $saldo -= $v;
            else if (stripos($m['descricao'], '(entrada)') !== false) $saldo += $v;
        }
    }
    $saldos[] = ['nome' => $c['nome'], 'saldo' => $saldo];
}

// --- 2) TOTAIS RÁPIDOS (14 Métricas) ---
$metrics = [
    // A Receber (Títulos)
    'receberHoje'    => (float)$pdo->query("SELECT SUM(saldoDevedor) FROM contas_receber WHERE status<>'RECEBIDO' AND dataVencimento='$hoje'")->fetchColumn(),
    'receberSemana'  => (float)$pdo->query("SELECT SUM(saldoDevedor) FROM contas_receber WHERE status<>'RECEBIDO' AND YEARWEEK(dataVencimento,1)=YEARWEEK('$hoje',1)")->fetchColumn(),
    'receberMes'     => (float)$pdo->query("SELECT SUM(saldoDevedor) FROM contas_receber WHERE status<>'RECEBIDO' AND MONTH(dataVencimento)=$mes AND YEAR(dataVencimento)=$ano")->fetchColumn(),
    'receberAtraso'  => (float)$pdo->query("SELECT SUM(saldoDevedor) FROM contas_receber WHERE status<>'RECEBIDO' AND dataVencimento<'$hoje'")->fetchColumn(),
    
    // Recebidos (Movimentos)
    'recebidosHoje'   => (float)$pdo->query("SELECT SUM(valor) FROM movimentos_financeiros WHERE tipo='ENTRADA' AND dataMovimento='$hoje'")->fetchColumn(),
    'recebidosSemana' => (float)$pdo->query("SELECT SUM(valor) FROM movimentos_financeiros WHERE tipo='ENTRADA' AND YEARWEEK(dataMovimento,1)=YEARWEEK('$hoje',1)")->fetchColumn(),
    'recebidosMes'    => (float)$pdo->query("SELECT SUM(valor) FROM movimentos_financeiros WHERE tipo='ENTRADA' AND MONTH(dataMovimento)=$mes AND YEAR(dataMovimento)=$ano")->fetchColumn(),

    // A Pagar (Títulos)
    'pagarHoje'      => (float)$pdo->query("SELECT SUM(saldoDevedor) FROM contas_pagar WHERE status<>'PAGO' AND dataVencimento='$hoje'")->fetchColumn(),
    'pagarSemana'    => (float)$pdo->query("SELECT SUM(saldoDevedor) FROM contas_pagar WHERE status<>'PAGO' AND YEARWEEK(dataVencimento,1)=YEARWEEK('$hoje',1)")->fetchColumn(),
    'pagarMes'       => (float)$pdo->query("SELECT SUM(saldoDevedor) FROM contas_pagar WHERE status<>'PAGO' AND MONTH(dataVencimento)=$mes AND YEAR(dataVencimento)=$ano")->fetchColumn(),
    'pagarAtraso'    => (float)$pdo->query("SELECT SUM(saldoDevedor) FROM contas_pagar WHERE status<>'PAGO' AND dataVencimento<'$hoje'")->fetchColumn(),

    // Pagos (Movimentos)
    'pagosHoje'       => (float)$pdo->query("SELECT SUM(valor) FROM movimentos_financeiros WHERE tipo IN ('SAIDA','TAXA') AND dataMovimento='$hoje'")->fetchColumn(),
    'pagosSemana'     => (float)$pdo->query("SELECT SUM(valor) FROM movimentos_financeiros WHERE tipo IN ('SAIDA','TAXA') AND YEARWEEK(dataMovimento,1)=YEARWEEK('$hoje',1)")->fetchColumn(),
    'pagosMes'        => (float)$pdo->query("SELECT SUM(valor) FROM movimentos_financeiros WHERE tipo IN ('SAIDA','TAXA') AND MONTH(dataMovimento)=$mes AND YEAR(dataMovimento)=$ano")->fetchColumn(),
];

// --- 3) GRÁFICOS ---
$chart = ['labels' => [], 'receitas' => [], 'despesas' => []];
for ($i = 5; $i >= 0; $i--) {
    $d = (new DateTime())->sub(new DateInterval("P{$i}M"));
    $mS = (int)$d->format('m'); $aS = (int)$d->format('Y');
    $chart['labels'][] = $d->format('M/y');
    $chart['receitas'][] = (float)$pdo->query("SELECT SUM(valor) FROM movimentos_financeiros WHERE tipo='ENTRADA' AND MONTH(dataMovimento)=$mS AND YEAR(dataMovimento)=$aS")->fetchColumn();
    $chart['despesas'][] = (float)$pdo->query("SELECT SUM(valor) FROM movimentos_financeiros WHERE tipo IN ('SAIDA','TAXA') AND MONTH(dataMovimento)=$mS AND YEAR(dataMovimento)=$aS")->fetchColumn();
}

$stP = $pdo->query("SELECT pc.grupo, SUM(m.valor) as total FROM movimentos_financeiros m JOIN plano_contas pc ON m.idPlanoConta = pc.id WHERE pc.tipo='DESPESA' AND MONTH(m.dataMovimento)=$mes AND YEAR(m.dataMovimento)=$ano GROUP BY pc.grupo");
$pie = ['labels' => [], 'values' => []];
foreach($stP->fetchAll() as $p) { $pie['labels'][] = $p['grupo']; $pie['values'][] = (float)$p['total']; }

// --- 4) TABELAS ---
$receber = $pdo->query("SELECT DATE_FORMAT(dataVencimento,'%d/%m') as venc, descricao, saldoDevedor as valor FROM contas_receber WHERE status<>'RECEBIDO' ORDER BY dataVencimento ASC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
$pagar = $pdo->query("SELECT DATE_FORMAT(dataVencimento,'%d/%m') as venc, descricao, saldoDevedor as valor FROM contas_pagar WHERE status<>'PAGO' ORDER BY dataVencimento ASC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);

json_out(['success'=>true, 'saldos'=>$saldos, 'metrics'=>$metrics, 'chart'=>$chart, 'pie'=>$pie, 'receber'=>$receber, 'pagar'=>$pagar]);