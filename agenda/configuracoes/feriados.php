<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../config.php';

auth_require();

$pageTitle = 'Feriados';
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
    $tipo = (string)($_POST['tipo'] ?? 'FIXO');
    $descricao = trim((string)($_POST['descricao'] ?? ''));
    $ativo = (int)($_POST['ativo'] ?? 1);

    $dia = isset($_POST['dia']) ? (int)$_POST['dia'] : null;
    $mes = isset($_POST['mes']) ? (int)$_POST['mes'] : null;
    $dataCompleta = trim((string)($_POST['dataCompleta'] ?? ''));

    if ($action === 'save') {
      if ($descricao === '') {
        $err = 'Informe a descrição.';
      } else {
        if (!in_array($tipo, ['FIXO','MOVEL'], true)) $tipo = 'FIXO';
        $ativo = ($ativo === 1) ? 1 : 0;

        if ($tipo === 'FIXO') {
          if (!$dia || !$mes) $err = 'Informe dia e mês para feriado fixo.';
          else {
            $dataCompletaDb = null;
            try {
              if ($id > 0) {
                $st = pdo()->prepare("UPDATE feriados SET tipo='FIXO', dia=:d, mes=:m, dataCompleta=NULL, descricao=:desc, ativo=:a WHERE id=:id");
                $st->execute([':d'=>$dia, ':m'=>$mes, ':desc'=>$descricao, ':a'=>$ativo, ':id'=>$id]);
                $msg = 'Feriado atualizado.';
              } else {
                $st = pdo()->prepare("INSERT INTO feriados (tipo,dia,mes,dataCompleta,descricao,ativo) VALUES ('FIXO',:d,:m,NULL,:desc,:a)");
                $st->execute([':d'=>$dia, ':m'=>$mes, ':desc'=>$descricao, ':a'=>$ativo]);
                $msg = 'Feriado criado.';
              }
            } catch (PDOException $e) {
              $err = 'Erro ao salvar.';
            }
          }
        } else {
          if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataCompleta)) $err = 'Informe a data completa para feriado móvel.';
          else {
            try {
              if ($id > 0) {
                $st = pdo()->prepare("UPDATE feriados SET tipo='MOVEL', dia=NULL, mes=NULL, dataCompleta=:dt, descricao=:desc, ativo=:a WHERE id=:id");
                $st->execute([':dt'=>$dataCompleta, ':desc'=>$descricao, ':a'=>$ativo, ':id'=>$id]);
                $msg = 'Feriado atualizado.';
              } else {
                $st = pdo()->prepare("INSERT INTO feriados (tipo,dia,mes,dataCompleta,descricao,ativo) VALUES ('MOVEL',NULL,NULL,:dt,:desc,:a)");
                $st->execute([':dt'=>$dataCompleta, ':desc'=>$descricao, ':a'=>$ativo]);
                $msg = 'Feriado criado.';
              }
            } catch (PDOException $e) {
              $err = 'Erro ao salvar.';
            }
          }
        }
      }
    }

    if ($action === 'delete' && $id > 0) {
      pdo()->prepare("DELETE FROM feriados WHERE id=:id")->execute([':id'=>$id]);
      $msg = 'Feriado excluído.';
    }
  }
}

$rows = pdo()->query("SELECT id,tipo,dia,mes,dataCompleta,descricao,ativo FROM feriados ORDER BY ativo DESC, tipo, mes, dia, dataCompleta")->fetchAll();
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
  <form method="post" id="formFer">
    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" id="id" value="0">

    <div class="row">
      <select name="tipo" id="tipo">
        <option value="FIXO">Fixo</option>
        <option value="MOVEL">Móvel</option>
      </select>

      <input class="input" type="number" name="dia" id="dia" placeholder="Dia" style="width:90px">
      <input class="input" type="number" name="mes" id="mes" placeholder="Mês" style="width:90px">

      <input class="input" type="date" name="dataCompleta" id="dataCompleta">

      <input class="input" style="flex:2;min-width:220px" name="descricao" id="descricao" placeholder="Descrição">

      <select name="ativo" id="ativo">
        <option value="1">Ativo</option>
        <option value="0">Inativo</option>
      </select>

      <button class="btn btn-primary" type="submit">Salvar</button>
      <button class="btn" type="button" id="limpar">Limpar</button>
    </div>
    <div style="color:#64748b;font-weight:700;margin-top:8px;">
      FIXO: preencha dia/mês. MÓVEL: preencha data completa.
    </div>
  </form>
</div>

<div class="card">
  <h3 style="margin:0 0 10px 0;">Lista</h3>
  <table>
    <thead>
      <tr>
        <th>Tipo</th>
        <th>Data</th>
        <th>Descrição</th>
        <th>Ativo</th>
        <th style="width:220px">Ações</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <?php
          $data = ($r['tipo']==='FIXO')
            ? sprintf('%02d/%02d', (int)$r['dia'], (int)$r['mes'])
            : date('d/m/Y', strtotime((string)$r['dataCompleta']));
        ?>
        <tr>
          <td><strong><?= h($r['tipo']) ?></strong></td>
          <td><?= h($data) ?></td>
          <td><?= h($r['descricao']) ?></td>
          <td><?= (int)$r['ativo'] === 1 ? 'Sim' : 'Não' ?></td>
          <td>
            <button class="btn" type="button"
              onclick='editar(<?= json_encode($r, JSON_UNESCAPED_UNICODE) ?>)'>Editar</button>
            <form method="post" style="display:inline">
              <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="btn btn-danger" type="submit" onclick="return confirm('Excluir este feriado?');">Excluir</button>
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
  document.getElementById('tipo').value = r.tipo;
  document.getElementById('descricao').value = r.descricao || '';
  document.getElementById('ativo').value = String(r.ativo ?? 1);

  document.getElementById('dia').value = r.dia || '';
  document.getElementById('mes').value = r.mes || '';
  document.getElementById('dataCompleta').value = r.dataCompleta || '';

  ajustarCampos();
  window.scrollTo({top:0, behavior:'smooth'});
}
function ajustarCampos(){
  const tipo = document.getElementById('tipo').value;
  const isFixo = (tipo === 'FIXO');
  document.getElementById('dia').disabled = !isFixo;
  document.getElementById('mes').disabled = !isFixo;
  document.getElementById('dataCompleta').disabled = isFixo;
}
document.getElementById('tipo').addEventListener('change', ajustarCampos);
document.getElementById('limpar').addEventListener('click', ()=>{
  document.getElementById('id').value = 0;
  document.getElementById('tipo').value = 'FIXO';
  document.getElementById('dia').value = '';
  document.getElementById('mes').value = '';
  document.getElementById('dataCompleta').value = '';
  document.getElementById('descricao').value = '';
  document.getElementById('ativo').value = '1';
  ajustarCampos();
});
ajustarCampos();
</script>

</body>
</html>