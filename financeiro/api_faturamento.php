<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';

auth_require();
header('Content-Type: application/json; charset=utf-8');

function json_response(bool $success, string $message, array $data = []): void {
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Sistema de Log Detalhado
 */
function fat_log(string $msg, array $ctx = []): void {
    $dir = __DIR__ . '/../logs';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $file = $dir . '/faturamento_' . date('Y-m-d') . '.log';
    $line = sprintf("[%s] %s %s%s", date('Y-m-d H:i:s'), $msg, (!empty($ctx) ? '| ' . json_encode($ctx, JSON_UNESCAPED_UNICODE) : ''), PHP_EOL);
    @file_put_contents($file, $line, FILE_APPEND);
}

/**
 * Busca valor e dia de vencimento vigentes no financeiro
 */
function get_financeiro_vigente(PDO $pdo, int $idPaciente, string $dataRef): ?array {
    $sql = "SELECT valor, diaVencimento FROM financeiro 
            WHERE idPaciente = ? AND dataVigencia <= ? 
            ORDER BY dataVigencia DESC LIMIT 1";
    $st = $pdo->prepare($sql);
    $st->execute([$idPaciente, $dataRef]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

$pdo = pdo();
$action = (string)($_GET['action'] ?? '');

try {
    // ==================== AÇÃO: PREVIEW ====================
    if ($action === 'preview') {
        $mes = (int)($_GET['mes'] ?? date('m'));
        $ano = (int)($_GET['ano'] ?? date('Y'));
        $dataRef = date('Y-m-t', strtotime("$ano-$mes-01"));

        $sql = "
            SELECT p.id, p.nomePaciente, p.nomeResponsavelFinanceiro,
                   COUNT(o.id) as total,
                   SUM(CASE WHEN s.cobrar = 'S' AND o.idFatura IS NULL THEN 1 ELSE 0 END) as pendentes
            FROM pacientes p
            INNER JOIN agenda_ocorrencias o ON o.idPaciente = p.id
            LEFT JOIN agenda_status s ON s.id = o.idStatus
            WHERE MONTH(o.data) = :mes AND YEAR(o.data) = :ano AND p.status = 'Ativo'
            GROUP BY p.id";

        $st = $pdo->prepare($sql);
        $st->execute(['mes' => $mes, 'ano' => $ano]);
        $dbRows = $st->fetchAll(PDO::FETCH_ASSOC);

        $rows = [];
        foreach ($dbRows as $r) {
            $fin = get_financeiro_vigente($pdo, (int)$r['id'], $dataRef);
            $valor = (float)($fin['valor'] ?? 0);
            $pendentes = (int)$r['pendentes'];

            $rows[] = [
                'idPaciente' => $r['id'],
                'nomePaciente' => $r['nomePaciente'],
                'nomeResponsavel' => $r['nomeResponsavelFinanceiro'] ?? '',
                'totalSessoes' => (int)$r['total'],
                'sessoesCobraveis' => $pendentes,
                'valorSessao' => $valor,
                'totalValor' => $pendentes * $valor,
                'jaFaturado' => ($pendentes == 0 ? 1 : 0)
            ];
        }
        json_response(true, 'Prévia carregada.', ['rows' => $rows]);
    }

    // ==================== AÇÃO: GERAR ====================
    if ($action === 'gerar') {
        $mes = (int)($_POST['mes'] ?? 0);
        $ano = (int)($_POST['ano'] ?? 0);
        $pacientesIds = json_decode((string)($_POST['pacientes'] ?? '[]'), true);
        $dataRef = date('Y-m-t', strtotime("$ano-$mes-01"));

        fat_log("Iniciando faturamento livre $mes/$ano", ['pacientes' => $pacientesIds]);

        $pdo->beginTransaction();
        $created = 0;
        $erros = [];

        foreach ($pacientesIds as $idPac) {
            try {
                // 1. Dados financeiros e Paciente
                $fin = get_financeiro_vigente($pdo, (int)$idPac, $dataRef);
                if (!$fin || (float)$fin['valor'] <= 0) throw new Exception("Sem valor configurado no financeiro.");

                $stP = $pdo->prepare("SELECT nomePaciente, nomeResponsavelFinanceiro FROM pacientes WHERE id = ?");
                $stP->execute([$idPac]);
                $pac = $stP->fetch(PDO::FETCH_ASSOC);

                // 2. Ocorrências (idFatura IS NULL garante que não cobramos a mesma sessão duas vezes)
                $stO = $pdo->prepare("SELECT o.*, s.nome as statusNome FROM agenda_ocorrencias o 
                                      JOIN agenda_status s ON s.id = o.idStatus 
                                      WHERE o.idPaciente = ? AND MONTH(o.data) = ? AND YEAR(o.data) = ? 
                                      AND s.cobrar = 'S' AND o.idFatura IS NULL FOR UPDATE");
                $stO->execute([$idPac, $mes, $ano]);
                $occs = $stO->fetchAll(PDO::FETCH_ASSOC);
                
                if (!$occs) {
                    fat_log("Paciente $idPac sem sessões pendentes.");
                    continue;
                }

                // 3. Calcular Vencimento (Dia configurado no mês seguinte)
                $diaVcto = (int)$fin['diaVencimento'];
                $vctoDate = date('Y-m-d', strtotime("+1 month", strtotime("$ano-$mes-$diaVcto")));

                // 4. Inserir Fatura
                $valorTotal = count($occs) * (float)$fin['valor'];
                $insFat = $pdo->prepare("INSERT INTO faturas (idPaciente, competenciaAno, competenciaMes, dataEmissao, dataVencimento, descricao, responsavelNome, valorTotal, status) 
                                         VALUES (?, ?, ?, CURDATE(), ?, ?, ?, ?, 'ABERTA')");
                $insFat->execute([$idPac, $ano, $mes, $vctoDate, "Faturamento $mes/$ano", $pac['nomeResponsavelFinanceiro'], $valorTotal]);
                $idFatura = (int)$pdo->lastInsertId();

                // 5. Itens e Contas a Receber
                foreach ($occs as $o) {
                    $pdo->prepare("INSERT INTO fatura_itens (idFatura, idOcorrencia, dataSessao, horaInicio, idStatus, statusNome, valorItem) VALUES (?,?,?,?,?,?,?)")
                        ->execute([$idFatura, $o['id'], $o['data'], $o['horaInicio'], $o['idStatus'], $o['statusNome'], $fin['valor']]);
                    
                    $pdo->prepare("UPDATE agenda_ocorrencias SET idFatura = ? WHERE id = ?")->execute([$idFatura, $o['id']]);
                }

                $pdo->prepare("INSERT INTO contas_receber (idFatura, idPaciente, descricao, competenciaAno, competenciaMes, dataEmissao, dataVencimento, valorOriginal, saldoDevedor, status) 
                               VALUES (?,?,?,?,?,CURDATE(),?,?,?,'ABERTO')")
                    ->execute([$idFatura, $idPac, "Fatura $mes/$ano", $ano, $mes, $vctoDate, $valorTotal, $valorTotal]);

                $created++;
                fat_log("Sucesso Paciente $idPac", ['fatura' => $idFatura]);

            } catch (Exception $e) {
                $erros[] = "Paciente $idPac: " . $e->getMessage();
                fat_log("Erro Paciente $idPac", ['msg' => $e->getMessage()]);
            }
        }

        $pdo->commit();
        json_response(true, "Processado: $created faturas geradas.", ['created' => $created, 'erros' => $erros]);
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fat_log("ERRO CRÍTICO", ['msg' => $e->getMessage()]);
    json_response(false, $e->getMessage());
}