<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../agenda/_lib.php';

auth_require();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { echo "ID inválido."; exit; }

$st = pdo()->prepare("
  SELECT
    f.*,
    p.nomePaciente
  FROM faturas f
  JOIN pacientes p ON p.id = f.idPaciente
  WHERE f.id = :id
");
$st->execute([':id'=>$id]);
$fatura = $st->fetch(PDO::FETCH_ASSOC);
if (!$fatura) { echo "Fatura não encontrada."; exit; }

$st2 = pdo()->prepare("
  SELECT dataSessao, horaInicio, descricao, cobravel, valorItem, statusNome, statusCobrar
  FROM fatura_itens
  WHERE idFatura = :id
  ORDER BY dataSessao ASC, horaInicio ASC
");
$st2->execute([':id'=>$id]);
$itens = $st2->fetchAll(PDO::FETCH_ASSOC);

$iniComp = sprintf('%04d-%02d-01', (int)$fatura['competenciaAno'], (int)$fatura['competenciaMes']);
$competenciaTxt = date('M/Y', strtotime($iniComp));

function fmtBr(string $ymd): string {
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) return $ymd;
  return substr($ymd,8,2).'/'.substr($ymd,5,2).'/'.substr($ymd,0,4);
}
function money($v): string {
  return number_format((float)$v, 2, ',', '.');
}

$whats = preg_replace('/\D+/', '', (string)($fatura['responsavelWhatsapp'] ?? ''));
$msg = "Olá, segue a fatura do(a) paciente ".$fatura['nomePaciente'].".\n".
       "Competência: ".$competenciaTxt."\n".
       "Vencimento: ".fmtBr((string)$fatura['dataVencimento'])."\n".
       "Total: R$ ".money($fatura['valorTotal'])."\n";
$waUrl = $whats ? ("https://wa.me/55".$whats."?text=".urlencode($msg)) : "";
?>
<!doctype html>
<html lang="pt-br">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Fatura #<?= (int)$fatura['id'] ?></title>
  <style>
    body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial; background:#f8fafc; margin:0; padding:18px;}
    .box{max-width:900px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:16px;}
    .row{display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between}
    .title{font-size:1.2rem;font-weight:900;margin:0}
    .muted{color:#64748b;font-weight:800}
    .grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:12px}
    @media(max-width:900px){.grid{grid-template-columns:1fr}}
    .card{border:1px solid #e2e8f0;border-radius:12px;padding:12px}
    .btn{display:inline-block;border-radius:10px;border:1px solid #cbd5e1;background:#fff;padding:8px 12px;font-weight:900;text-decoration:none;color:#0f172a}
    .btn-primary{background:#0f172a;color:#fff;border-color:#0f172a}
    table{width:100%;border-collapse:collapse;margin-top:12px}
    th,td{padding:8px;border-bottom:1px solid #eef2f7;text-align:left;font-weight:800}
    th{background:#f8fafc;color:#475569}
    td.r{text-align:right}
    .tag{display:inline-block;padding:2px 8px;border-radius:999px;font-weight:900;font-size:.78rem}
    .tag.ok{background:#ecfdf5;color:#065f46;border:1px solid #86efac}
    .tag.no{background:#fff7ed;color:#7c2d12;border:1px solid #fed7aa}
  </style>
</head>
<body>
  <div class="box">
    <div class="row">
      <div>
        <h1 class="title">Fatura #<?= (int)$fatura['id'] ?></h1>
        <div class="muted">Competência: <?= h($competenciaTxt) ?></div>
      </div>
      <div class="row">
        <?php if ($waUrl): ?>
          <a class="btn btn-primary" href="<?= h($waUrl) ?>" target="_blank" rel="noopener">WhatsApp</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="grid">
      <div class="card">
        <div class="muted">Paciente</div>
        <div style="font-weight:900;"><?= h($fatura['nomePaciente']) ?></div>
        <div class="muted" style="margin-top:10px;">Vencimento</div>
        <div style="font-weight:900;"><?= h(fmtBr((string)$fatura['dataVencimento'])) ?></div>
      </div>

      <div class="card">
        <div class="muted">Responsável financeiro</div>
        <div style="font-weight:900;"><?= h((string)$fatura['responsavelNome']) ?></div>
        <div class="muted"><?= h((string)$fatura['responsavelEmail']) ?></div>
        <div class="muted"><?= h((string)$fatura['responsavelWhatsapp']) ?></div>
        <div class="muted" style="margin-top:10px;">Total</div>
        <div style="font-weight:900;">R$ <?= h(money($fatura['valorTotal'])) ?></div>
      </div>
    </div>

    <div class="card" style="margin-top:12px;">
      <div class="row">
        <div>
          <div class="muted">Multa</div>
          <div style="font-weight:900;"><?= $fatura['multa'] === null ? '—' : ('R$ '.money($fatura['multa'])) ?></div>
        </div>
        <div>
          <div class="muted">Juros</div>
          <div style="font-weight:900;"><?= $fatura['juros'] === null ? '—' : ('R$ '.money($fatura['juros'])) ?></div>
        </div>
      </div>
    </div>

    <table>
      <thead>
        <tr>
          <th>Data</th>
          <th>Hora</th>
          <th>Status</th>
          <th>Item</th>
          <th class="r">Valor</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($itens as $it): ?>
          <tr>
            <td><?= h(fmtBr((string)$it['dataSessao'])) ?></td>
            <td><?= h(substr((string)$it['horaInicio'],0,5)) ?></td>
            <td><?= h((string)$it['statusNome']) ?></td>
            <td>
              <?= h((string)$it['descricao']) ?>
              <?php if (($it['cobravel'] ?? 'N') === 'S'): ?>
                <span class="tag ok">cobrada</span>
              <?php else: ?>
                <span class="tag no">não cobrada</span>
              <?php endif; ?>
            </td>
            <td class="r">R$ <?= h(money($it['valorItem'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <div class="row" style="margin-top:12px;">
      <div class="muted">Emitida em: <?= h(fmtBr((string)$fatura['dataEmissao'])) ?></div>
      <div style="font-weight:900;">Total: R$ <?= h(money($fatura['valorTotal'])) ?></div>
    </div>
  </div>
</body>
</html>