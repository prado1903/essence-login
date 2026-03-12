<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../config.php';

auth_require();

$pageTitle = 'Status da Agenda';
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
    $nome = trim((string)($_POST['nome'] ?? ''));
    $cobrar = (string)($_POST['cobrar'] ?? 'S');
    $cor = trim((string)($_POST['cor'] ?? ''));
    $ordem = (int)($_POST['ordem'] ?? 0);
    $ativo = (int)($_POST['ativo'] ?? 1);

    if ($action === 'save') {
      if ($nome === '') {
        $err = 'Informe o nome do status.';
      } else {
        if (!in_array($cobrar, ['S','N'], true)) $cobrar = 'S';
        $cor = ($cor === '') ? null : $cor;
        $ativo = ($ativo === 1) ? 1 : 0;

        try {
          if ($id > 0) {
            $st = pdo()->prepare("UPDATE agenda_status SET nome=:n, cobrar=:c, cor=:cor, ordem=:o, ativo=:a WHERE id=:id");
            $st->execute([':n'=>$nome, ':c'=>$cobrar, ':cor'=>$cor, ':o'=>$ordem, ':a'=>$ativo, ':id'=>$id]);
            $msg = 'Status atualizado.';
          } else {
            $st = pdo()->prepare("INSERT INTO agenda_status (nome, cobrar, cor, ordem, ativo) VALUES (:n,:c,:cor,:o,:a)");
            $st->execute([':n'=>$nome, ':c'=>$cobrar, ':cor'=>$cor, ':o'=>$ordem, ':a'=>$ativo]);
            $msg = 'Status criado.';
          }
        } catch (PDOException $e) {
          if ((int)$e->errorInfo[1] === 1062) $err = 'Já existe um status com esse nome.';
          else $err = 'Erro ao salvar.';
        }
      }
    }

    if ($action === 'delete' && $id > 0) {
      // bloquear exclusão se estiver em uso
      $st = pdo()->prepare("SELECT COUNT(*) AS total FROM agenda_ocorrencias WHERE idStatus=:id");
      $st->execute([':id'=>$id]);
      $total = (int)$st->fetchColumn();

      if ($total > 0) {
        $err = 'Não é possível excluir: este status já está em uso na agenda.';
      } else {
        pdo()->prepare("DELETE FROM agenda_status WHERE id=:id")->execute([':id'=>$id]);
        $msg = 'Status excluído.';
      }
    }
  }
}

$rows = pdo()->query("SELECT id, nome, cobrar, cor, ordem, ativo FROM agenda_status ORDER BY ordem, nome")->fetchAll();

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
    .pill{display:inline-flex;align-items:center;padding:3px 10px;border-radius:999px;font-weight:900;font-size:.85rem}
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
  <form method="post" id="formStatus">
    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" id="id" value="0">

    <div class="row">
      <input class="input" style="flex:2;min-width:220px" name="nome" id="nome" placeholder="Nome do status">
      <select name="cobrar" id="cobrar">
        <option value="S">Cobrar: Sim</option>
        <option value="N">Cobrar: Não</option>
      </select>
      <input class="input" name="cor" id="cor" placeholder="Cor (ex.: #16a34a)" style="min-width:180px">
      <input class="input" type="number" name="ordem" id="ordem" value="0" style="width:110px">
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
        <th>Nome</th>
        <th>Cobrar</th>
        <th>Cor</th>
        <th>Ordem</th>
        <th>Ativo</th>
        <th style="width:220px">Ações</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><strong><?= h($r['nome']) ?></strong></td>
          <td><?= h($r['cobrar']) ?></td>
          <td><?= $r['cor'] ? '<span class="pill" style="border:1px solid #e2e8f0;background:'.$r['cor'].';color:#fff;">'.h($r['cor']).'</span>' : '—' ?></td>
          <td><?= (int)$r['ordem'] ?></td>
          <td><?= (int)$r['ativo'] === 1 ? 'Sim' : 'Não' ?></td>
          <td>
            <button class="btn" type="button"
              onclick='editar(<?= json_encode($r, JSON_UNESCAPED_UNICODE) ?>)'>Editar</button>

            <form method="post" style="display:inline">
              <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="btn btn-danger" type="submit" onclick="return confirm('Excluir este status?');">Excluir</button>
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
  document.getElementById('nome').value = r.nome || '';
  document.getElementById('cobrar').value = r.cobrar || 'S';
  document.getElementById('cor').value = r.cor || '';
  document.getElementById('ordem').value = r.ordem || 0;
  document.getElementById('ativo').value = String(r.ativo ?? 1);
  window.scrollTo({top: 0, behavior:'smooth'});
}
document.getElementById('limpar').addEventListener('click', ()=>{
  document.getElementById('id').value = 0;
  document.getElementById('nome').value = '';
  document.getElementById('cobrar').value = 'S';
  document.getElementById('cor').value = '';
  document.getElementById('ordem').value = 0;
  document.getElementById('ativo').value = '1';
});
</script>

</body>
</html>