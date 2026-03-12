<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../config.php';

auth_require();

$pageTitle = 'Férias';
$csrf = csrf_token();

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_validate($_POST['csrf_token'] ?? null)) {
    $err = 'CSRF inválido.';
  } else {
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $ini = trim((string)($_POST['dataInicio'] ?? ''));
    $fim = trim((string)($_POST['dataFim'] ?? ''));
    $descricao = trim((string)($_POST['descricao'] ?? ''));
    $ativo = (int)($_POST['ativo'] ?? 1);

    if ($action === 'save') {
      if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim)) {
        $err = 'Informe data início e fim.';
      } elseif ($ini > $fim) {
        $err = 'Data início não pode ser maior que data fim.';
      } else {
        $ativo = ($ativo === 1) ? 1 : 0;
        $descricao = ($descricao === '') ? null : $descricao;

        if ($id > 0) {
          $st = pdo()->prepare("UPDATE ferias SET dataInicio=:i, dataFim=:f, descricao=:d, ativo=:a WHERE id=:id");
          $st->execute([':i'=>$ini, ':f'=>$fim, ':d'=>$descricao, ':a'=>$ativo, ':id'=>$id]);
          $msg = 'Férias atualizadas.';
        } else {
          $st = pdo()->prepare("INSERT INTO ferias (dataInicio,dataFim,descricao,ativo) VALUES (:i,:f,:d,:a)");
          $st->execute([':i'=>$ini, ':f'=>$fim, ':d'=>$descricao, ':a'=>$ativo]);
          $msg = 'Férias cadastradas.';
        }
      }
    }

    if ($action === 'delete' && $id > 0) {
      pdo()->prepare("DELETE FROM ferias WHERE id=:id")->execute([':id'=>$id]);
      $msg = 'Registro excluído.';
    }
  }
}

$rows = pdo()->query("SELECT id,dataInicio,dataFim,descricao,ativo FROM ferias ORDER BY ativo DESC, dataInicio DESC")->fetchAll();
?>
<!doctype html>
<html lang="pt-br">
<head>
  <meta charset="utf-8">
  <title><?= h($pageTitle) ?></title>
  <style>
    body{font-family:system-ui,Segoe UI,Arial;margin:20px;background:#f8fafc}
    .card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:14px;margin-bottom:14px}
    .row{display:flex;gap:10px;flex-wrap:wrap}
    .input,select{height:38px;border-radius:10px;border:1px solid #cbd5e1;padding:0 10px}
    .btn{height:38px;border-radius:10px;border:1px solid #cbd5e1;background:#fff;font-weight:800;padding:0 12px;cursor:pointer}
    .btn-primary{background:#2563eb;border-color:#2563eb;color:#fff}
    .btn-danger{background:#dc2626;border-color:#dc2626;color:#fff}
    table{width:100%;border-collapse:separate;border-spacing:0;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden}
    th,td{padding:10px;border-bottom:1px solid #eef2f7}
    tr:last-child td{border-bottom:0}
    th{text-align:left;background:#f1f5f9}
  </style>
</head>
<body>

<div class="card">
  <h2 style="margin:0 0 10px 0;"><?= h($pageTitle) ?></h2>
  <?php if ($msg): ?><div style="color:#065f46;font-weight:900;"><?= h($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div style="color:#991b1b;font-weight:900;"><?= h($err) ?></div><?php endif; ?>
</div>

<div class="card">
  <h3 style="margin:0 0 10px 0;">Novo / Editar</h3>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" id="id" value="0">

    <div class="row">
      <input class="input" type="date" name="dataInicio" id="dataInicio">
      <input class="input" type="date" name="dataFim" id="dataFim">
      <input class="input" name="descricao" id="descricao" placeholder="Descrição (opcional)" style="flex:2;min-width:220px">
      <select name="ativo" id="ativo">
        <option value="1">Ativo</option>
        <option value="0">Inativo</option>
      </select>
      <button class="btn btn-primary" type="submit">Salvar</button>
      <button class="btn" type="button" id="limpar">Limpar</button>
    </div>
  </form>
</div>

<div class="card">
  <h3 style="margin:0 0 10px 0;">Lista</h3>
  <table>
    <thead>
      <tr>
        <th>Início</th>
        <th>Fim</th>
        <th>Descrição</th>
        <th>Ativo</th>
        <th style="width:220px">Ações</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= h(date('d/m/Y', strtotime($r['dataInicio']))) ?></td>
          <td><?= h(date('d/m/Y', strtotime($r['dataFim']))) ?></td>
          <td><?= h((string)($r['descricao'] ?? '')) ?></td>
          <td><?= (int)$r['ativo'] === 1 ? 'Sim' : 'Não' ?></td>
          <td>
            <button class="btn" type="button"
              onclick='editar(<?= json_encode($r, JSON_UNESCAPED_UNICODE) ?>)'>Editar</button>
            <form method="post" style="display:inline">
              <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="btn btn-danger" type="submit" onclick="return confirm('Excluir este período?');">Excluir</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<script>
function editar(r){
  document.getElementById('id').value = r.id;
  document.getElementById('dataInicio').value = r.dataInicio;
  document.getElementById('dataFim').value = r.dataFim;
  document.getElementById('descricao').value = r.descricao || '';
  document.getElementById('ativo').value = String(r.ativo ?? 1);
  window.scrollTo({top:0, behavior:'smooth'});
}
document.getElementById('limpar').addEventListener('click', ()=>{
  document.getElementById('id').value = 0;
  document.getElementById('dataInicio').value = '';
  document.getElementById('dataFim').value = '';
  document.getElementById('descricao').value = '';
  document.getElementById('ativo').value = '1';
});
</script>

</body>
</html>