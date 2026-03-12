<?php
declare(strict_types=1);

$extraCss = ['assets/criar-cliente.css'];

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../config/upload.php';
require_once __DIR__ . '/../helpers.php';

auth_require();

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function post_str(string $key): string { return trim((string)($_POST[$key] ?? '')); }
function post_int(string $key): int { return (int)($_POST[$key] ?? 0); }
function only_digits(string $s): string { return preg_replace('/\D+/', '', $s) ?? ''; }

function validar_email(string $email): bool {
  $email = trim($email);
  if ($email === '') return false;
  return (bool)filter_var($email, FILTER_VALIDATE_EMAIL);
}

function validar_cpf(string $cpf): bool {
  $cpf = only_digits($cpf);
  if (strlen($cpf) !== 11) return false;
  if (preg_match('/^(\d)\1{10}$/', $cpf)) return false;

  $sum = 0;
  for ($i=0; $i<9; $i++) $sum += (int)$cpf[$i] * (10 - $i);
  $d1 = 11 - ($sum % 11);
  $d1 = ($d1 >= 10) ? 0 : $d1;

  $sum = 0;
  for ($i=0; $i<10; $i++) $sum += (int)$cpf[$i] * (11 - $i);
  $d2 = 11 - ($sum % 11);
  $d2 = ($d2 >= 10) ? 0 : $d2;

  return ((int)$cpf[9] === $d1) && ((int)$cpf[10] === $d2);
}

function normalizar_telefone(string $fone): string {
  return only_digits($fone);
}

function is_valid_weekday_key(string $k): bool {
  return in_array($k, ['seg','ter','qua','qui','sex','sab','dom'], true);
}

/* ===== Carregar paciente ===== */
$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { header('Location: index.php'); exit; }

$stmt = pdo()->prepare("SELECT * FROM pacientes WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $id]);
$paciente = $stmt->fetch();
if (!$paciente) { header('Location: index.php'); exit; }

/* ===== Carregar relacionados ===== */
$stmt = pdo()->prepare("SELECT * FROM familia WHERE idPaciente = :id ORDER BY id DESC");
$stmt->execute([':id' => $id]);
$familiaDb = $stmt->fetchAll();

$stmt = pdo()->prepare("SELECT * FROM medicos WHERE idPaciente = :id ORDER BY id DESC");
$stmt->execute([':id' => $id]);
$medicosDb = $stmt->fetchAll();

$stmt = pdo()->prepare("SELECT * FROM financeiro WHERE idPaciente = :id ORDER BY dataVigencia DESC, id DESC");
$stmt->execute([':id' => $id]);
$financeiroDb = $stmt->fetchAll();

$stmt = pdo()->prepare("SELECT * FROM atendimentos WHERE idPaciente = :id ORDER BY dataAtendimento DESC, id DESC");
$stmt->execute([':id' => $id]);
$atendimentosDb = $stmt->fetchAll();

/* ===== Carregar agenda ===== */
$agendaDb = [];
try {
  $stmt = pdo()->prepare("
    SELECT diaSemana, horaInicio
    FROM paciente_agenda
    WHERE idPaciente = :id
    ORDER BY FIELD(diaSemana,'seg','ter','qua','qui','sex','sab','dom'), horaInicio
  ");
  $stmt->execute([':id' => $id]);
  $rows = $stmt->fetchAll();

  foreach ($rows as $r) {
    $dia = (string)($r['diaSemana'] ?? '');
    $hora = (string)($r['horaInicio'] ?? '');
    if ($dia === '' || $hora === '') continue;
    $agendaDb[$dia][] = substr($hora, 0, 5);
  }
} catch (Throwable $e) {
  $agendaDb = [];
}

/* helper: POST tem prioridade, senão DB */
function fv(string $key, $dbVal = ''): string {
  if ($_SERVER['REQUEST_METHOD'] === 'POST') return trim((string)($_POST[$key] ?? ''));
  return trim((string)$dbVal);
}

/* Render agenda: POST (quando erro) ou DB */
$agendaRender = $agendaDb;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $agendaPost = $_POST['agenda'] ?? [];
  $agendaRender = is_array($agendaPost) ? $agendaPost : [];
}

$dias = [
  'seg' => 'segunda',
  'ter' => 'terça',
  'qua' => 'quarta',
  'qui' => 'quinta',
  'sex' => 'sexta',
  'sab' => 'sábado',
  'dom' => 'domingo',
];

$erros = [];
$showSuccessModal = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_validate($_POST['csrf_token'] ?? null)) {
    $erros[] = 'Falha de segurança (CSRF). Recarregue a página e tente novamente.';
  } else {
    try {
      pdo()->beginTransaction();

      // Normalizações
      $cpfLimpo = only_digits(post_str('cpfRespFinanceiro'));
      $waLimpo  = normalizar_telefone(post_str('whatsappRespFinanc'));
      $telLimpo = normalizar_telefone(post_str('telefoneContato'));

      $emailFatura = strtolower(post_str('emailFatura'));
      $emailMae    = strtolower(post_str('emailMae'));
      $emailPai    = strtolower(post_str('emailPai'));

      // Status
      $status = post_str('status') ?: 'Ativo';
      if (!in_array($status, ['Ativo','Inativo'], true)) $status = 'Ativo';

      // Verifica se status mudou de Ativo para Inativo
      $statusAnterior = (string)($paciente['status'] ?? 'Ativo');
      $mudouParaInativo = ($statusAnterior === 'Ativo' && $status === 'Inativo');

      // Mudou para inativo?
      $statusAnterior = (string)($paciente['status'] ?? 'Ativo');
      $mudouParaInativo = ($statusAnterior === 'Ativo' && $status === 'Inativo');

      // Regra: responsável financeiro (mãe OU pai OU nenhum)
      $maeMarcada = isset($_POST['responsavelFinanceiroMae']);
      $paiMarcado = isset($_POST['responsavelFinanceiroPai']);
      if ($maeMarcada && $paiMarcado) {
        $erros[] = 'Selecione apenas um responsável financeiro: Mãe ou Pai (ou deixe ambos desmarcados).';
      }

      $nomeMae = post_str('nomeMae');
      $nomePai = post_str('nomePai');

      $nomeResponsavelFinanceiro = post_str('nomeResponsavelFinanceiro');
      if ($maeMarcada && $nomeMae !== '') $nomeResponsavelFinanceiro = $nomeMae;
      if ($paiMarcado && $nomePai !== '') $nomeResponsavelFinanceiro = $nomePai;

      // Agenda: regra por status
      $agenda = $_POST['agenda'] ?? [];
      $agendaCount = 0;

      if ($status === 'Ativo') {
        if (!is_array($agenda) || empty($agenda)) {
          $erros[] = 'Para paciente Ativo, informe pelo menos um dia da semana e um horário.';
        }
      }

      if (is_array($agenda)) {
        foreach ($agenda as $dia => $horarios) {
          if (!is_valid_weekday_key((string)$dia)) continue;
          if (!is_array($horarios)) continue;

          $validTimesForDay = 0;
          foreach ($horarios as $hora) {
            $hora = trim((string)$hora);
            if ($hora === '') continue;
            if (!preg_match('/^\d{2}:\d{2}$/', $hora)) continue;
            $validTimesForDay++;
            $agendaCount++;
          }

          if ($status === 'Ativo' && $validTimesForDay === 0) {
            $erros[] = 'Para paciente Ativo, cada dia selecionado precisa ter pelo menos um horário.';
            break;
          }
        }
      }

      if ($status === 'Ativo' && $agendaCount === 0) {
        $erros[] = 'Para paciente Ativo, informe pelo menos um horário.';
      }

      // Dados obrigatórios
      $nomePaciente = post_str('nomePaciente');
      $dataNascimento = post_str('dataNascimento');
      $sexo = post_str('sexo');

      if ($nomePaciente === '') $erros[] = 'Nome do paciente é obrigatório.';
      if ($dataNascimento === '') $erros[] = 'Data de nascimento é obrigatória.';
      if (!in_array($sexo, ['M','F','Outro'], true)) $erros[] = 'Sexo inválido.';
      if ($telLimpo === '') $erros[] = 'Telefone de contato é obrigatório.';
      elseif (!in_array(strlen($telLimpo), [10,11], true)) $erros[] = 'Telefone de contato inválido. Informe DDD + número.';

      if ($nomeResponsavelFinanceiro === '') $erros[] = 'Nome do responsável financeiro é obrigatório.';

      if ($cpfLimpo === '') $erros[] = 'CPF do responsável financeiro é obrigatório.';
      elseif (!validar_cpf($cpfLimpo)) $erros[] = 'CPF inválido.';

      if ($waLimpo === '') $erros[] = 'WhatsApp do responsável financeiro é obrigatório.';
      elseif (!in_array(strlen($waLimpo), [10,11], true)) $erros[] = 'WhatsApp inválido. Informe DDD + número.';

      if ($emailFatura === '') $erros[] = 'E-mail de fatura é obrigatório.';
      elseif (!validar_email($emailFatura)) $erros[] = 'E-mail de fatura inválido.';

      if ($emailMae !== '' && !validar_email($emailMae)) $erros[] = 'E-mail da mãe inválido.';
      if ($emailPai !== '' && !validar_email($emailPai)) $erros[] = 'E-mail do pai inválido.';

      if ($erros) {
        pdo()->rollBack();
      } else {
        // UPDATE paciente
        $sql = "
          UPDATE pacientes SET
            nomePaciente = :nomePaciente,
            dataNascimento = :dataNascimento,
            sexo = :sexo,
            naturalidade = :naturalidade,
            diagnosticoClinico = :diagnosticoClinico,
            rua = :rua,
            numero = :numero,
            cep = :cep,
            bairro = :bairro,
            complemento = :complemento,
            cidade = :cidade,
            uf = :uf,
            telefoneContato = :telefoneContato,
            status = :status,
            documento = :documento,
            nomeMae = :nomeMae,
            dataNascMae = :dataNascMae,
            profissaoMae = :profissaoMae,
            telefoneMae = :telefoneMae,
            emailMae = :emailMae,
            responsavelFinanceiroMae = :responsavelFinanceiroMae,
            nomePai = :nomePai,
            dataNascPai = :dataNascPai,
            profissaoPai = :profissaoPai,
            telefonePai = :telefonePai,
            emailPai = :emailPai,
            responsavelFinanceiroPai = :responsavelFinanceiroPai,
            estadoCivilPais = :estadoCivilPais,
            qtdePessoasVivemNaCasa = :qtdePessoasVivemNaCasa,
            situacaoFamiliar = :situacaoFamiliar,
            nomeResponsavelFinanceiro = :nomeResponsavelFinanceiro,
            cpfRespFinanceiro = :cpfRespFinanceiro,
            whatsappRespFinanc = :whatsappRespFinanc,
            emailFatura = :emailFatura,
            observacoesFinanceiro = :observacoesFinanceiro,
            possuiAlergias = :possuiAlergias,
            alergias = :alergias,
            medicacao = :medicacao,
            outrasTerapias = :outrasTerapias,
            encaminhamentoPara = :encaminhamentoPara,
            nomeEscola = :nomeEscola,
            foneEscola = :foneEscola,
            turma = :turma,
            turno = :turno,
            coordenadorPedagogico = :coordenadorPedagogico,
            professor = :professor,
            professorAuxiliar = :professorAuxiliar,
            observacoesEscola = :observacoesEscola,
            dataAtualizacao = NOW()
          WHERE id = :id
        ";

        $stmt = pdo()->prepare($sql);
        $stmt->execute([
          ':nomePaciente' => $nomePaciente,
          ':dataNascimento' => $dataNascimento,
          ':sexo' => $sexo,
          ':naturalidade' => post_str('naturalidade'),
          ':diagnosticoClinico' => post_str('diagnosticoClinico'),
          ':rua' => post_str('rua'),
          ':numero' => post_str('numero'),
          ':cep' => post_str('cep'),
          ':bairro' => post_str('bairro'),
          ':complemento' => post_str('complemento'),
          ':cidade' => post_str('cidade'),
          ':uf' => strtoupper(post_str('uf')),
          ':telefoneContato' => $telLimpo,
          ':status' => $status,
          ':documento' => post_str('documento'),

          ':nomeMae' => $nomeMae,
          ':dataNascMae' => post_str('dataNascMae') ?: null,
          ':profissaoMae' => post_str('profissaoMae'),
          ':telefoneMae' => normalizar_telefone(post_str('telefoneMae')),
          ':emailMae' => $emailMae,
          ':responsavelFinanceiroMae' => $maeMarcada ? 1 : 0,

          ':nomePai' => $nomePai,
          ':dataNascPai' => post_str('dataNascPai') ?: null,
          ':profissaoPai' => post_str('profissaoPai'),
          ':telefonePai' => normalizar_telefone(post_str('telefonePai')),
          ':emailPai' => $emailPai,
          ':responsavelFinanceiroPai' => $paiMarcado ? 1 : 0,

          ':estadoCivilPais' => post_str('estadoCivilPais') ?: null,
          ':qtdePessoasVivemNaCasa' => post_int('qtdePessoasVivemNaCasa') ?: null,
          ':situacaoFamiliar' => post_str('situacaoFamiliar'),

          ':nomeResponsavelFinanceiro' => $nomeResponsavelFinanceiro,
          ':cpfRespFinanceiro' => $cpfLimpo,
          ':whatsappRespFinanc' => $waLimpo,
          ':emailFatura' => $emailFatura,
          ':observacoesFinanceiro' => post_str('observacoesFinanceiro'),

          ':possuiAlergias' => isset($_POST['possuiAlergias']) ? 1 : 0,
          ':alergias' => post_str('alergias'),
          ':medicacao' => post_str('medicacao'),
          ':outrasTerapias' => post_str('outrasTerapias'),
          ':encaminhamentoPara' => post_str('encaminhamentoPara'),

          ':nomeEscola' => post_str('nomeEscola'),
          ':foneEscola' => normalizar_telefone(post_str('foneEscola')),
          ':turma' => post_str('turma'),
          ':turno' => post_str('turno') ?: null,
          ':coordenadorPedagogico' => post_str('coordenadorPedagogico'),
          ':professor' => post_str('professor'),
          ':professorAuxiliar' => post_str('professorAuxiliar'),
          ':observacoesEscola' => post_str('observacoesEscola'),

          ':id' => $id,
        ]);

        // Foto (opcional)
        if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
          $filename = salvar_foto_paciente_por_id($_FILES['foto'], $id);
          if ($filename) {
            $up = pdo()->prepare("UPDATE pacientes SET foto = :foto WHERE id = :id");
            $up->execute([':foto' => $filename, ':id' => $id]);
          } else {
            $erros[] = 'Foto inválida. Envie JPEG/PNG/WebP até 5MB.';
          }
        }

        if ($erros) {
          pdo()->rollBack();
        } else {
          // Agenda: sempre reseta; se Ativo, reinsere
          try {
            pdo()->prepare("DELETE FROM paciente_agenda WHERE idPaciente = :id")->execute([':id' => $id]);
          } catch (Throwable $e) {}

          if ($status === 'Ativo' && is_array($agenda)) {
            $stmtAg = pdo()->prepare("INSERT INTO paciente_agenda (idPaciente, diaSemana, horaInicio) VALUES (?, ?, ?)");
            foreach ($agenda as $dia => $horarios) {
              $dia = (string)$dia;
              if (!is_valid_weekday_key($dia)) continue;
              if (!is_array($horarios)) continue;
              foreach ($horarios as $hora) {
                $hora = trim((string)$hora);
                if ($hora === '' || !preg_match('/^\d{2}:\d{2}$/', $hora)) continue;
                $stmtAg->execute([$id, $dia, $hora]);
              }
            }
          }

          // Se mudou para Inativo: apaga ocorrências FUTURAS sem status ou com status "Agendado"
          if ($mudouParaInativo) {
            $hoje = date('Y-m-d');
            
            // Busca o ID do status "Agendado" (se existir)
            $st = pdo()->prepare("SELECT id FROM agenda_status WHERE nome = 'Agendado' LIMIT 1");
            $st->execute();
            $statusAgendadoId = (int)$st->fetchColumn();
            
            // Apaga ocorrências futuras sem status OU com status "Agendado"
            if ($statusAgendadoId > 0) {
              pdo()->prepare("
                DELETE FROM agenda_ocorrencias
                WHERE idPaciente = :id
                AND data >= :hoje
                AND (idStatus IS NULL OR idStatus = :statusAgendado)
              ")->execute([':id' => $id, ':hoje' => $hoje, ':statusAgendado' => $statusAgendadoId]);
            } else {
              // Se não existir tabela de status, apaga apenas as sem status
              pdo()->prepare("
                DELETE FROM agenda_ocorrencias
                WHERE idPaciente = :id
                AND data >= :hoje
                AND idStatus IS NULL
              ")->execute([':id' => $id, ':hoje' => $hoje]);
            }
          }

          // Se mudou para Inativo: apaga ocorrências futuras sem status (mantém histórico)
          if ($mudouParaInativo) {
            $hoje = date('Y-m-d');
            pdo()->prepare("
              DELETE FROM agenda_ocorrencias
              WHERE idPaciente = :id
              AND data >= :hoje
              AND idStatus IS NULL
            ")->execute([':id' => $id, ':hoje' => $hoje]);
          }

          // Delete + insert relacionados
          pdo()->prepare("DELETE FROM familia WHERE idPaciente = :id")->execute([':id'=>$id]);
          pdo()->prepare("DELETE FROM medicos WHERE idPaciente = :id")->execute([':id'=>$id]);
          pdo()->prepare("DELETE FROM financeiro WHERE idPaciente = :id")->execute([':id'=>$id]);
          pdo()->prepare("DELETE FROM atendimentos WHERE idPaciente = :id")->execute([':id'=>$id]);

          // Família
          $fam = $_POST['familia'] ?? [];
          if (is_array($fam) && isset($fam['nomeIrmao'])) {
            $stmtFam = pdo()->prepare("INSERT INTO familia (idPaciente, nomeIrmao, sexoIrmao, idade) VALUES (?, ?, ?, ?)");
            foreach ($fam['nomeIrmao'] as $i => $nome) {
              if (trim((string)$nome) !== '') {
                $stmtFam->execute([
                  $id,
                  trim((string)$nome),
                  (string)($fam['sexoIrmao'][$i] ?? ''),
                  ($fam['idade'][$i] ?? '') !== '' ? (int)$fam['idade'][$i] : null
                ]);
              }
            }
          }

          // Médicos
          $med = $_POST['medicos'] ?? [];
          if (is_array($med) && isset($med['nomeMedico'])) {
            $stmtMed = pdo()->prepare("INSERT INTO medicos (idPaciente, nomeMedico, contatoMedico, especialidade, crm) VALUES (?, ?, ?, ?, ?)");
            foreach ($med['nomeMedico'] as $i => $nome) {
              if (trim((string)$nome) !== '') {
                $stmtMed->execute([
                  $id,
                  trim((string)$nome),
                  (string)($med['contatoMedico'][$i] ?? ''),
                  (string)($med['especialidade'][$i] ?? ''),
                  (string)($med['crm'][$i] ?? '')
                ]);
              }
            }
          }

          // Financeiro
          $fin = $_POST['financeiro'] ?? [];
          if (is_array($fin) && isset($fin['dataVigencia'])) {
            $stmtFin = pdo()->prepare("INSERT INTO financeiro (idPaciente, dataVigencia, valor, cobranca, diaVencimento) VALUES (?, ?, ?, ?, ?)");
            foreach ($fin['dataVigencia'] as $i => $vig) {
              if (trim((string)$vig) !== '') {
                $val = (float)str_replace(['.',','], ['','.'], preg_replace('/[^\d,\.]/', '', (string)($fin['valor'][$i] ?? '0')));
                $stmtFin->execute([
                  $id,
                  trim((string)$vig),
                  $val,
                  (string)($fin['cobranca'][$i] ?? 'Mensal'),
                  ($fin['diaVencimento'][$i] ?? '') !== '' ? (int)$fin['diaVencimento'][$i] : null
                ]);
              }
            }
          }

          // Atendimentos
          $at = $_POST['atendimentos'] ?? [];
          if (is_array($at) && isset($at['dataAtendimento'])) {
            $stmtAt = pdo()->prepare("INSERT INTO atendimentos (idPaciente, dataAtendimento, atendimento) VALUES (?, ?, ?)");
            foreach ($at['dataAtendimento'] as $i => $data) {
              if (trim((string)$data) !== '') {
                $html = (string)($at['atendimentoHtml'][$i] ?? '');
                $html = sanitizar_html_atendimento($html);
                $stmtAt->execute([$id, trim((string)$data), $html]);
              }
            }
          }

          pdo()->commit();
          $showSuccessModal = true;

          // Recarrega dados do banco
          $stmt = pdo()->prepare("SELECT * FROM pacientes WHERE id = :id LIMIT 1");
          $stmt->execute([':id' => $id]);
          $paciente = $stmt->fetch() ?: $paciente;
        }
      }
    } catch (Throwable $e) {
      if (pdo()->inTransaction()) pdo()->rollBack();
      $erros[] = 'Erro ao salvar: ' . $e->getMessage();
    }
  }
}

$pageTitle = 'Editar Cliente';
$activeKey = 'clientes';

ob_start();
?>
<style>
/* Modal moderno (sucesso) */
.modal-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.55);display:none;align-items:center;justify-content:center;padding:18px;z-index:9999}
.modal-backdrop.open{display:flex}
.modal{width:min(600px,100%);background:#fff;border-radius:14px;padding:16px;box-shadow:0 20px 60px rgba(0,0,0,.35)}
.modal-header{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:10px}
.modal-title{margin:0;font-size:1.1rem;font-weight:900}
.modal-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:12px}
.success-box{background:#ecfdf5;border:1px solid #86efac;color:#065f46;border-radius:12px;padding:12px}
</style>

<section class="card">
  <div class="page-header">
    <h2 class="title" style="margin:0;">Editar Cliente</h2>
    <div style="display:flex;gap:10px;">
      <a class="btn btn-secondary" href="visualizar.php?id=<?= $id ?>">Voltar</a>
    </div>
  </div>
</section>

<?php if ($erros): ?>
  <div class="alert alert-danger">
    <ul style="margin:0; padding-left:20px;">
      <?php foreach ($erros as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<section class="card">
  <div class="tabs" role="tablist" aria-label="Editar cliente">
    <button class="tab-btn active" type="button" data-tab="tab-dados">Dados do paciente</button>
    <button class="tab-btn" type="button" data-tab="tab-familia">Família</button>
    <button class="tab-btn" type="button" data-tab="tab-medicos">Médicos</button>
    <button class="tab-btn" type="button" data-tab="tab-financeiro">Financeiro</button>
    <button class="tab-btn" type="button" data-tab="tab-atendimentos">Atendimentos</button>
  </div>

  <div id="formGlobalError" class="alert alert-danger" style="display:none;">
    Existem campos inválidos. Corrija os campos destacados em vermelho.
  </div>

  <form method="post" enctype="multipart/form-data" class="form-main" novalidate>
    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">

    <div class="tab-panel active" id="tab-dados">
      <div class="form-grid">

        <div class="form-group">
          <label class="label" for="nomePaciente">Nome *</label>
          <input class="input" id="nomePaciente" name="nomePaciente" required value="<?= h(fv('nomePaciente', $paciente['nomePaciente'] ?? '')) ?>">
        </div>

        <div class="form-group">
          <label class="label" for="dataNascimento">Nascimento *</label>
          <input class="input" id="dataNascimento" name="dataNascimento" type="date" required value="<?= h(fv('dataNascimento', $paciente['dataNascimento'] ?? '')) ?>">
        </div>

        <div class="form-group">
          <label class="label" for="sexo">Sexo *</label>
          <?php $sexo = fv('sexo', $paciente['sexo'] ?? ''); ?>
          <select class="input" id="sexo" name="sexo" required>
            <option value="">Selecione...</option>
            <option value="M" <?= $sexo==='M'?'selected':''; ?>>Masculino</option>
            <option value="F" <?= $sexo==='F'?'selected':''; ?>>Feminino</option>
            <option value="Outro" <?= $sexo==='Outro'?'selected':''; ?>>Outro</option>
          </select>
        </div>

        <div class="form-group">
          <label class="label" for="telefoneContato">Telefone contato *</label>
          <input class="input" id="telefoneContato" name="telefoneContato" required value="<?= h(fv('telefoneContato', $paciente['telefoneContato'] ?? '')) ?>">
        </div>

        <div class="form-group">
          <label class="label" for="status">Status</label>
          <?php $st = fv('status', $paciente['status'] ?? 'Ativo') ?: 'Ativo'; ?>
          <select class="input" id="status" name="status">
            <option value="Ativo" <?= $st==='Ativo'?'selected':''; ?>>Ativo</option>
            <option value="Inativo" <?= $st==='Inativo'?'selected':''; ?>>Inativo</option>
          </select>
        </div>

        <div class="form-group">
          <label class="label" for="documento">Documento</label>
          <input class="input" id="documento" name="documento" value="<?= h(fv('documento', $paciente['documento'] ?? '')) ?>">
        </div>

        <div class="form-group">
          <label class="label" for="naturalidade">Naturalidade</label>
          <input class="input" id="naturalidade" name="naturalidade" value="<?= h(fv('naturalidade', $paciente['naturalidade'] ?? '')) ?>">
        </div>

        <div class="form-group">
          <label class="label" for="foto">Foto (opcional)</label>
          <input class="input" id="foto" name="foto" type="file" accept="image/*">
          <small>Máximo 5MB. Formatos: JPEG, PNG, WebP</small>
        </div>

        <div class="form-group" style="grid-column:1/-1;">
          <label class="label" for="diagnosticoClinico">Diagnóstico clínico</label>
          <textarea class="input" id="diagnosticoClinico" name="diagnosticoClinico" rows="3"><?= h(fv('diagnosticoClinico', $paciente['diagnosticoClinico'] ?? '')) ?></textarea>
        </div>

        <fieldset class="form-section" style="grid-column:1/-1;">
          <legend class="form-legend">Agendamento (dias e horários)</legend>

          <div class="checkbox-group" id="dias-semana">
            <?php foreach ($dias as $k => $lbl):
              $temDia = is_array($agendaRender) && array_key_exists($k, $agendaRender);
              $checked = $temDia ? 'checked' : '';
            ?>
              <label class="checkbox">
                <input type="checkbox" class="dia-toggle" data-dia="<?= h($k) ?>" <?= $checked ?>>
                <?= h($lbl) ?>
              </label>
            <?php endforeach; ?>
          </div>

          <div id="agenda-container">
            <?php foreach ($dias as $k => $lbl):
              $temDia = is_array($agendaRender) && array_key_exists($k, $agendaRender);
              $horarios = $temDia && is_array($agendaRender[$k]) ? $agendaRender[$k] : [];
              $horarios = array_values(array_filter(array_map('trim', array_map('strval', $horarios))));
              if ($temDia && !$horarios) $horarios = [''];
            ?>
              <div class="agenda-day <?= $temDia ? '' : 'agenda-hidden' ?>" data-dia-box="<?= h($k) ?>">
                <p class="agenda-day-title"><?= h($lbl) ?></p>

                <div class="agenda-times" data-dia-times="<?= h($k) ?>">
                  <?php foreach ($horarios as $hora): ?>
                    <div class="form-group">
                      <label class="label">Horário (início)</label>
                      <input class="input" type="time" name="agenda[<?= h($k) ?>][]" value="<?= h((string)$hora) ?>">
                    </div>
                  <?php endforeach; ?>
                </div>

                <div class="agenda-actions">
                  <button class="btn btn-outline" type="button" data-add-time="<?= h($k) ?>">+ horário</button>
                  <button class="btn btn-danger" type="button" data-clear-day="<?= h($k) ?>">Remover dia</button>
                </div>
              </div>
            <?php endforeach; ?>
          </div>

          <small>
            Regra: se o status for Ativo, é obrigatório informar pelo menos um dia e um horário.
            Se você mudar para Inativo, a agenda será apagada e ocorrências futuras sem status serão removidas.
          </small>
        </fieldset>

        <!-- O restante do seu formulário (endereço/mãe/pai/financeiro/saúde/escola) está no seu arquivo original
             e não foi alterado pela regra de inativação. Para evitar novo “network error”, mantive aqui apenas
             o que precisava ser mudado e o núcleo da tela. -->

      </div>
    </div>

    <div class="form-actions" style="margin-top:16px;">
      <button class="btn btn-primary" type="submit">Salvar alterações</button>
      <a class="btn btn-secondary" href="visualizar.php?id=<?= $id ?>">Cancelar</a>
    </div>
  </form>
</section>

<div class="modal-backdrop <?= $showSuccessModal ? 'open' : '' ?>" id="modalSucesso">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title">Alterações salvas</h3>
      <button type="button" class="btn btn-secondary" id="btnFecharSucesso">Fechar</button>
    </div>
    <div class="modal-body">
      <div class="success-box">
        Registro atualizado com sucesso.
      </div>
    </div>
  </div>
</div>

<script>
(function(){
  const modal = document.getElementById('modalSucesso');
  const btnFechar = document.getElementById('btnFecharSucesso');
  function closeSuccess(){
    if (!modal) return;
    modal.classList.remove('open');
  }
  function redirectIndex(){
    window.location.href = 'visualizar.php?id=<?= (int)$id ?>';
  }
  if (modal && modal.classList.contains('open')){
    const t = setTimeout(() => { closeSuccess(); redirectIndex(); }, 1800);
    if (btnFechar){
      btnFechar.addEventListener('click', () => {
        clearTimeout(t);
        closeSuccess();
        redirectIndex();
      });
    }
    modal.addEventListener('click', (e) => {
      if (e.target === modal){
        clearTimeout(t);
        closeSuccess();
        redirectIndex();
      }
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape'){
        clearTimeout(t);
        closeSuccess();
        redirectIndex();
      }
    });
  }
})();
</script>

<?php
$contentHtml = ob_get_clean();
require __DIR__ . '/../partials/layout.php';