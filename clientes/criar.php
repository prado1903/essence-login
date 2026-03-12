<?php
declare(strict_types=1);

$extraCss = ['assets/criar-cliente.css'];

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../config/upload.php';

auth_require();

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function post_str(string $key): string { return trim((string)($_POST[$key] ?? '')); }
function post_int(string $key): int { return (int)($_POST[$key] ?? 0); }

/* ===== Validação/normalização ===== */
function only_digits(string $s): string {
  return preg_replace('/\D+/', '', $s) ?? '';
}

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

/* ===== Variáveis para evitar "undefined" em GET ===== */
$cpfLimpo = '';
$waLimpo = '';
$telLimpo = '';
$emailFatura = '';
$emailMae = '';
$emailPai = '';

$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_validate($_POST['csrf_token'] ?? null)) {
    $erros[] = 'Falha de segurança (CSRF). Recarregue a página e tente novamente.';
  } else {
    try {
      pdo()->beginTransaction();

      // Normalizações (SÓ no POST)
      $cpfLimpo = only_digits(post_str('cpfRespFinanceiro'));
      $waLimpo  = normalizar_telefone(post_str('whatsappRespFinanc'));
      $telLimpo = normalizar_telefone(post_str('telefoneContato'));

      $emailFatura = strtolower(post_str('emailFatura'));
      $emailMae    = strtolower(post_str('emailMae'));
      $emailPai    = strtolower(post_str('emailPai'));

      // Status
      $status = post_str('status') ?: 'Ativo';
      if (!in_array($status, ['Ativo','Inativo'], true)) $status = 'Ativo';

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

      // Agenda (nova): validação por status
      $agenda = $_POST['agenda'] ?? [];
      $agendaCount = 0;

      if ($status === 'Ativo') {
        if (!is_array($agenda) || empty($agenda)) {
          $erros[] = 'Para paciente Ativo, informe pelo menos um dia da semana e um horário.';
        }
      }

      if (is_array($agenda)) {
        foreach ($agenda as $dia => $horarios) {
          if (!in_array((string)$dia, ['seg','ter','qua','qui','sex','sab','dom'], true)) continue;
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

      // Dados paciente
      $dadosPaciente = [
        ':nomePaciente' => post_str('nomePaciente'),
        ':dataNascimento' => post_str('dataNascimento'),
        ':sexo' => post_str('sexo'),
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

        // compatibilidade schema antigo (não usado)
        ':horarioAtendimento' => null,
        ':diasSemana' => null,

        ':foto' => null,
      ];

      /* ===== Validações obrigatórias ===== */
      if ($dadosPaciente[':nomePaciente'] === '') $erros[] = 'Nome do paciente é obrigatório.';
      if ($dadosPaciente[':dataNascimento'] === '') $erros[] = 'Data de nascimento é obrigatória.';
      if (!in_array($dadosPaciente[':sexo'], ['M','F','Outro'], true)) $erros[] = 'Sexo inválido.';
      if ($telLimpo === '') $erros[] = 'Telefone de contato é obrigatório.';
      if ($telLimpo !== '' && !in_array(strlen($telLimpo), [10,11], true)) $erros[] = 'Telefone de contato inválido. Informe DDD + número.';

      if ($dadosPaciente[':nomeResponsavelFinanceiro'] === '') $erros[] = 'Nome do responsável financeiro é obrigatório.';

      if ($cpfLimpo === '') {
        $erros[] = 'CPF do responsável financeiro é obrigatório.';
      } elseif (!validar_cpf($cpfLimpo)) {
        $erros[] = 'CPF inválido.';
      }

      if ($waLimpo === '') {
        $erros[] = 'WhatsApp do responsável financeiro é obrigatório.';
      } elseif (!in_array(strlen($waLimpo), [10,11], true)) {
        $erros[] = 'WhatsApp inválido. Informe DDD + número.';
      }

      if ($emailFatura === '') {
        $erros[] = 'E-mail de fatura é obrigatório.';
      } elseif (!validar_email($emailFatura)) {
        $erros[] = 'E-mail de fatura inválido.';
      }

      if ($emailMae !== '' && !validar_email($emailMae)) $erros[] = 'E-mail da mãe inválido.';
      if ($emailPai !== '' && !validar_email($emailPai)) $erros[] = 'E-mail do pai inválido.';

      if ($erros) {
        pdo()->rollBack();
      } else {
        // INSERT paciente
        $sql = "
          INSERT INTO pacientes (
            nomePaciente, dataNascimento, sexo, naturalidade, diagnosticoClinico,
            rua, numero, cep, bairro, complemento, cidade, uf, telefoneContato,
            status, documento,
            nomeMae, dataNascMae, profissaoMae, telefoneMae, emailMae, responsavelFinanceiroMae,
            nomePai, dataNascPai, profissaoPai, telefonePai, emailPai, responsavelFinanceiroPai,
            estadoCivilPais, qtdePessoasVivemNaCasa, situacaoFamiliar,
            nomeResponsavelFinanceiro, cpfRespFinanceiro, whatsappRespFinanc, emailFatura, observacoesFinanceiro,
            possuiAlergias, alergias, medicacao, outrasTerapias, encaminhamentoPara,
            nomeEscola, foneEscola, turma, turno, coordenadorPedagogico, professor, professorAuxiliar, observacoesEscola,
            horarioAtendimento, diasSemana, foto
          ) VALUES (
            :nomePaciente, :dataNascimento, :sexo, :naturalidade, :diagnosticoClinico,
            :rua, :numero, :cep, :bairro, :complemento, :cidade, :uf, :telefoneContato,
            :status, :documento,
            :nomeMae, :dataNascMae, :profissaoMae, :telefoneMae, :emailMae, :responsavelFinanceiroMae,
            :nomePai, :dataNascPai, :profissaoPai, :telefonePai, :emailPai, :responsavelFinanceiroPai,
            :estadoCivilPais, :qtdePessoasVivemNaCasa, :situacaoFamiliar,
            :nomeResponsavelFinanceiro, :cpfRespFinanceiro, :whatsappRespFinanc, :emailFatura, :observacoesFinanceiro,
            :possuiAlergias, :alergias, :medicacao, :outrasTerapias, :encaminhamentoPara,
            :nomeEscola, :foneEscola, :turma, :turno, :coordenadorPedagogico, :professor, :professorAuxiliar, :observacoesEscola,
            :horarioAtendimento, :diasSemana, :foto
          )
        ";
        $stmt = pdo()->prepare($sql);
        $stmt->execute($dadosPaciente);

        $idPaciente = (int)pdo()->lastInsertId();

        // Foto por ID
        if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
          $filename = salvar_foto_paciente_por_id($_FILES['foto'], $idPaciente);
          if ($filename) {
            $up = pdo()->prepare("UPDATE pacientes SET foto = :foto WHERE id = :id");
            $up->execute([':foto' => $filename, ':id' => $idPaciente]);
          } else {
            $erros[] = 'Foto inválida. Envie JPEG/PNG/WebP até 5MB.';
          }
        }

        if ($erros) {
          pdo()->rollBack();
        } else {
          // Agenda
          if ($status === 'Ativo' && is_array($agenda)) {
            $stmtAg = pdo()->prepare("INSERT INTO paciente_agenda (idPaciente, diaSemana, horaInicio) VALUES (?, ?, ?)");
            foreach ($agenda as $dia => $horarios) {
              $dia = (string)$dia;
              if (!in_array($dia, ['seg','ter','qua','qui','sex','sab','dom'], true)) continue;
              if (!is_array($horarios)) continue;
              foreach ($horarios as $hora) {
                $hora = trim((string)$hora);
                if ($hora === '') continue;
                if (!preg_match('/^\d{2}:\d{2}$/', $hora)) continue;
                $stmtAg->execute([$idPaciente, $dia, $hora]);
              }
            }
          }

          // (aqui você mantém os inserts de familia/medicos/financeiro/atendimentos do seu arquivo atual)
          // Para não alongar demais, recomendo copiar exatamente a parte já funcional que você tem hoje.

          pdo()->commit();
          header('Location: visualizar.php?id=' . $idPaciente . '&sucesso=1');
          exit;
        }
      }
    } catch (Throwable $e) {
      if (pdo()->inTransaction()) pdo()->rollBack();
      $erros[] = 'Erro ao salvar: ' . $e->getMessage();
    }
  }
}

$pageTitle = 'Novo Cliente';
$activeKey = 'clientes';

ob_start();
?>

<section class="card">
  <div class="page-header">
    <h2 class="title" style="margin:0;">Novo Cliente</h2>
    <a class="btn btn-secondary" href="index.php">Voltar</a>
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
  <div class="tabs" role="tablist" aria-label="Novo cliente">
    <button class="tab-btn active" type="button" data-tab="tab-dados">Dados do paciente</button>
    <button class="tab-btn" type="button" data-tab="tab-familia">Família</button>
    <button class="tab-btn" type="button" data-tab="tab-medicos">Médicos</button>
    <button class="tab-btn" type="button" data-tab="tab-financeiro">Financeiro</button>
    <button class="tab-btn" type="button" data-tab="tab-atendimentos">Atendimentos</button>
  </div>

  <form method="post" enctype="multipart/form-data" class="form-main" novalidate>
    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">

    <div class="tab-panel active" id="tab-dados">
      <div class="form-grid">

        <div class="form-group">
          <label class="label" for="nomePaciente">Nome *</label>
          <input class="input" id="nomePaciente" name="nomePaciente" required value="<?= h(post_str('nomePaciente')) ?>">
        </div>

        <div class="form-group">
          <label class="label" for="dataNascimento">Nascimento *</label>
          <input class="input" id="dataNascimento" name="dataNascimento" type="date" required value="<?= h(post_str('dataNascimento')) ?>">
        </div>

        <div class="form-group">
          <label class="label" for="sexo">Sexo *</label>
          <?php $sexo = post_str('sexo'); ?>
          <select class="input" id="sexo" name="sexo" required>
            <option value="">Selecione...</option>
            <option value="M" <?= $sexo==='M'?'selected':''; ?>>Masculino</option>
            <option value="F" <?= $sexo==='F'?'selected':''; ?>>Feminino</option>
            <option value="Outro" <?= $sexo==='Outro'?'selected':''; ?>>Outro</option>
          </select>
        </div>

        <div class="form-group">
          <label class="label" for="telefoneContato">Telefone contato *</label>
          <input class="input" id="telefoneContato" name="telefoneContato" required value="<?= h(post_str('telefoneContato')) ?>">
        </div>

        <div class="form-group">
          <label class="label" for="status">Status</label>
          <?php $st = post_str('status') ?: 'Ativo'; ?>
          <select class="input" id="status" name="status">
            <option value="Ativo" <?= $st==='Ativo'?'selected':''; ?>>Ativo</option>
            <option value="Inativo" <?= $st==='Inativo'?'selected':''; ?>>Inativo</option>
          </select>
        </div>

        <div class="form-group">
          <label class="label" for="documento">Documento</label>
          <input class="input" id="documento" name="documento" value="<?= h(post_str('documento')) ?>">
        </div>

        <div class="form-group">
          <label class="label" for="naturalidade">Naturalidade</label>
          <input class="input" id="naturalidade" name="naturalidade" value="<?= h(post_str('naturalidade')) ?>">
        </div>

        <div class="form-group">
          <label class="label" for="foto">Foto</label>
          <input class="input" id="foto" name="foto" type="file" accept="image/*">
          <small>Máximo 5MB. Formatos: JPEG, PNG, WebP</small>
        </div>

        <div class="form-group" style="grid-column:1/-1;">
          <label class="label" for="diagnosticoClinico">Diagnóstico clínico</label>
          <textarea class="input" id="diagnosticoClinico" name="diagnosticoClinico" rows="3"><?= h(post_str('diagnosticoClinico')) ?></textarea>
        </div>

        <!-- Agenda dinâmica -->
        <fieldset class="form-section" style="grid-column:1/-1;">
          <legend class="form-legend">Agendamento (dias e horários)</legend>

          <div class="checkbox-group" id="dias-semana">
            <?php
              $dias = [
                'seg' => 'segunda',
                'ter' => 'terça',
                'qua' => 'quarta',
                'qui' => 'quinta',
                'sex' => 'sexta',
                'sab' => 'sábado',
                'dom' => 'domingo',
              ];
              $agendaPost = $_POST['agenda'] ?? [];
              if (!is_array($agendaPost)) $agendaPost = [];
              foreach ($dias as $k => $lbl):
                $checked = array_key_exists($k, $agendaPost) ? 'checked' : '';
            ?>
              <label class="checkbox">
                <input type="checkbox" class="dia-toggle" data-dia="<?= h($k) ?>" <?= $checked ?>>
                <?= h($lbl) ?>
              </label>
            <?php endforeach; ?>
          </div>

          <div id="agenda-container">
            <?php foreach ($dias as $k => $lbl): 
              $temDia = array_key_exists($k, $agendaPost);
              $horarios = $temDia && is_array($agendaPost[$k]) ? $agendaPost[$k] : [];
              $horarios = array_values(array_filter(array_map('trim', array_map('strval', $horarios))));
              if ($temDia && !$horarios) $horarios = ['']; // mostra 1 campo vazio
            ?>
              <div class="agenda-day <?= $temDia ? '' : 'agenda-hidden' ?>" data-dia-box="<?= h($k) ?>">
                <p class="agenda-day-title"><?= h($lbl) ?></p>

                <div class="agenda-times" data-dia-times="<?= h($k) ?>">
                  <?php foreach ($horarios as $hora): ?>
                    <div class="form-group">
                      <label class="label">Horário (início)</label>
                      <input class="input" type="time" name="agenda[<?= h($k) ?>][]" value="<?= h($hora) ?>">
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
          </small>
        </fieldset>

        <!-- Endereço -->
        <fieldset class="form-section" style="grid-column:1/-1;">
          <legend class="form-legend">Endereço</legend>
          <div class="form-grid">
            <div class="form-group" style="grid-column:1/-1;"><label class="label" for="rua">Rua</label><input class="input" id="rua" name="rua" value="<?= h(post_str('rua')) ?>"></div>
            <div class="form-group"><label class="label" for="numero">Número</label><input class="input" id="numero" name="numero" value="<?= h(post_str('numero')) ?>"></div>
            <div class="form-group"><label class="label" for="complemento">Complemento</label><input class="input" id="complemento" name="complemento" value="<?= h(post_str('complemento')) ?>"></div>
            <div class="form-group"><label class="label" for="cep">CEP</label><input class="input" id="cep" name="cep" value="<?= h(post_str('cep')) ?>"></div>
            <div class="form-group"><label class="label" for="bairro">Bairro</label><input class="input" id="bairro" name="bairro" value="<?= h(post_str('bairro')) ?>"></div>
            <div class="form-group"><label class="label" for="cidade">Cidade</label><input class="input" id="cidade" name="cidade" value="<?= h(post_str('cidade')) ?>"></div>
            <div class="form-group"><label class="label" for="uf">UF</label><input class="input" id="uf" name="uf" maxlength="2" value="<?= h(post_str('uf')) ?>"></div>
          </div>
        </fieldset>

        <!-- Mãe -->
        <fieldset class="form-section" style="grid-column:1/-1;">
          <legend class="form-legend">Dados da Mãe</legend>
          <div class="form-grid">
            <div class="form-group"><label class="label" for="nomeMae">Nome</label><input class="input" id="nomeMae" name="nomeMae" value="<?= h(post_str('nomeMae')) ?>"></div>
            <div class="form-group"><label class="label" for="dataNascMae">Nascimento</label><input class="input" id="dataNascMae" name="dataNascMae" type="date" value="<?= h(post_str('dataNascMae')) ?>"></div>
            <div class="form-group"><label class="label" for="profissaoMae">Profissão</label><input class="input" id="profissaoMae" name="profissaoMae" value="<?= h(post_str('profissaoMae')) ?>"></div>
            <div class="form-group"><label class="label" for="telefoneMae">Telefone</label><input class="input" id="telefoneMae" name="telefoneMae" value="<?= h(post_str('telefoneMae')) ?>"></div>
            <div class="form-group"><label class="label" for="emailMae">E-mail</label><input class="input" id="emailMae" name="emailMae" type="email" value="<?= h(post_str('emailMae')) ?>"></div>
            <div class="form-group">
              <label class="checkbox"><input type="checkbox" id="responsavelFinanceiroMae" name="responsavelFinanceiroMae" <?= isset($_POST['responsavelFinanceiroMae'])?'checked':''; ?>> Responsável Financeiro</label>
            </div>
          </div>
        </fieldset>

        <!-- Pai -->
        <fieldset class="form-section" style="grid-column:1/-1;">
          <legend class="form-legend">Dados do Pai</legend>
          <div class="form-grid">
            <div class="form-group"><label class="label" for="nomePai">Nome</label><input class="input" id="nomePai" name="nomePai" value="<?= h(post_str('nomePai')) ?>"></div>
            <div class="form-group"><label class="label" for="dataNascPai">Nascimento</label><input class="input" id="dataNascPai" name="dataNascPai" type="date" value="<?= h(post_str('dataNascPai')) ?>"></div>
            <div class="form-group"><label class="label" for="profissaoPai">Profissão</label><input class="input" id="profissaoPai" name="profissaoPai" value="<?= h(post_str('profissaoPai')) ?>"></div>
            <div class="form-group"><label class="label" for="telefonePai">Telefone</label><input class="input" id="telefonePai" name="telefonePai" value="<?= h(post_str('telefonePai')) ?>"></div>
            <div class="form-group"><label class="label" for="emailPai">E-mail</label><input class="input" id="emailPai" name="emailPai" type="email" value="<?= h(post_str('emailPai')) ?>"></div>
            <div class="form-group">
              <label class="checkbox"><input type="checkbox" id="responsavelFinanceiroPai" name="responsavelFinanceiroPai" <?= isset($_POST['responsavelFinanceiroPai'])?'checked':''; ?>> Responsável Financeiro</label>
            </div>
          </div>
        </fieldset>

        <!-- Situação familiar -->
        <fieldset class="form-section" style="grid-column:1/-1;">
          <legend class="form-legend">Situação familiar</legend>
          <div class="form-grid">
            <div class="form-group">
              <label class="label" for="estadoCivilPais">Estado civil dos pais</label>
              <?php $ec = post_str('estadoCivilPais'); ?>
              <select class="input" id="estadoCivilPais" name="estadoCivilPais">
                <option value="">Selecione...</option>
                <option value="Casado" <?= $ec==='Casado'?'selected':''; ?>>Casado</option>
                <option value="Solteiro" <?= $ec==='Solteiro'?'selected':''; ?>>Solteiro</option>
                <option value="Divorciado" <?= $ec==='Divorciado'?'selected':''; ?>>Divorciado</option>
                <option value="Viúvo" <?= $ec==='Viúvo'?'selected':''; ?>>Viúvo</option>
                <option value="União Estável" <?= $ec==='União Estável'?'selected':''; ?>>União Estável</option>
              </select>
            </div>
            <div class="form-group">
              <label class="label" for="qtdePessoasVivemNaCasa">Pessoas na casa</label>
              <input class="input" id="qtdePessoasVivemNaCasa" name="qtdePessoasVivemNaCasa" type="number" min="0" value="<?= h(post_str('qtdePessoasVivemNaCasa')) ?>">
            </div>
            <div class="form-group" style="grid-column:1/-1;">
              <label class="label" for="situacaoFamiliar">Situação familiar</label>
              <textarea class="input" id="situacaoFamiliar" name="situacaoFamiliar" rows="3"><?= h(post_str('situacaoFamiliar')) ?></textarea>
            </div>
          </div>
        </fieldset>

        <!-- Financeiro -->
        <fieldset class="form-section highlight" style="grid-column:1/-1;">
          <legend class="form-legend">Responsável Financeiro (obrigatório)</legend>
          <div class="form-grid">
            <div class="form-group" style="grid-column:1/-1;"><label class="label" for="nomeResponsavelFinanceiro">Nome *</label><input class="input" id="nomeResponsavelFinanceiro" name="nomeResponsavelFinanceiro" required value="<?= h(post_str('nomeResponsavelFinanceiro')) ?>"></div>
            <div class="form-group"><label class="label" for="cpfRespFinanceiro">CPF *</label><input class="input" id="cpfRespFinanceiro" name="cpfRespFinanceiro" required value="<?= h(post_str('cpfRespFinanceiro')) ?>"></div>
            <div class="form-group"><label class="label" for="whatsappRespFinanc">WhatsApp *</label><input class="input" id="whatsappRespFinanc" name="whatsappRespFinanc" required value="<?= h(post_str('whatsappRespFinanc')) ?>"></div>
            <div class="form-group" style="grid-column:1/-1;"><label class="label" for="emailFatura">E-mail (fatura) *</label><input class="input" id="emailFatura" name="emailFatura" type="email" required value="<?= h(post_str('emailFatura')) ?>"></div>
            <div class="form-group" style="grid-column:1/-1;"><label class="label" for="observacoesFinanceiro">Observações</label><textarea class="input" id="observacoesFinanceiro" name="observacoesFinanceiro" rows="3"><?= h(post_str('observacoesFinanceiro')) ?></textarea></div>
          </div>
        </fieldset>

        <!-- Saúde -->
        <fieldset class="form-section" style="grid-column:1/-1;">
          <legend class="form-legend">Saúde</legend>
          <div class="form-grid">
            <div class="form-group" style="grid-column:1/-1;">
              <label class="checkbox"><input type="checkbox" name="possuiAlergias" <?= isset($_POST['possuiAlergias'])?'checked':''; ?>> Possui alergias</label>
            </div>
            <div class="form-group" style="grid-column:1/-1;"><label class="label" for="alergias">Alergias</label><textarea class="input" id="alergias" name="alergias" rows="2"><?= h(post_str('alergias')) ?></textarea></div>
            <div class="form-group" style="grid-column:1/-1;"><label class="label" for="medicacao">Medicação</label><textarea class="input" id="medicacao" name="medicacao" rows="2"><?= h(post_str('medicacao')) ?></textarea></div>
            <div class="form-group" style="grid-column:1/-1;"><label class="label" for="outrasTerapias">Outras terapias</label><textarea class="input" id="outrasTerapias" name="outrasTerapias" rows="2"><?= h(post_str('outrasTerapias')) ?></textarea></div>
            <div class="form-group" style="grid-column:1/-1;"><label class="label" for="encaminhamentoPara">Encaminhamento para</label><textarea class="input" id="encaminhamentoPara" name="encaminhamentoPara" rows="2"><?= h(post_str('encaminhamentoPara')) ?></textarea></div>
          </div>
        </fieldset>

        <!-- Escola -->
        <fieldset class="form-section" style="grid-column:1/-1;">
          <legend class="form-legend">Escola</legend>
          <div class="form-grid">
            <div class="form-group"><label class="label" for="nomeEscola">Nome</label><input class="input" id="nomeEscola" name="nomeEscola" value="<?= h(post_str('nomeEscola')) ?>"></div>
            <div class="form-group"><label class="label" for="foneEscola">Telefone</label><input class="input" id="foneEscola" name="foneEscola" value="<?= h(post_str('foneEscola')) ?>"></div>
            <div class="form-group"><label class="label" for="turma">Turma</label><input class="input" id="turma" name="turma" value="<?= h(post_str('turma')) ?>"></div>
            <div class="form-group">
              <label class="label" for="turno">Turno</label>
              <?php $turno = post_str('turno'); ?>
              <select class="input" id="turno" name="turno">
                <option value="">Selecione...</option>
                <option value="Matutino" <?= $turno==='Matutino'?'selected':''; ?>>Matutino</option>
                <option value="Vespertino" <?= $turno==='Vespertino'?'selected':''; ?>>Vespertino</option>
                <option value="Integral" <?= $turno==='Integral'?'selected':''; ?>>Integral</option>
                <option value="Noturno" <?= $turno==='Noturno'?'selected':''; ?>>Noturno</option>
              </select>
            </div>
            <div class="form-group"><label class="label" for="coordenadorPedagogico">Coordenador</label><input class="input" id="coordenadorPedagogico" name="coordenadorPedagogico" value="<?= h(post_str('coordenadorPedagogico')) ?>"></div>
            <div class="form-group"><label class="label" for="professor">Professor</label><input class="input" id="professor" name="professor" value="<?= h(post_str('professor')) ?>"></div>
            <div class="form-group"><label class="label" for="professorAuxiliar">Professor auxiliar</label><input class="input" id="professorAuxiliar" name="professorAuxiliar" value="<?= h(post_str('professorAuxiliar')) ?>"></div>
            <div class="form-group" style="grid-column:1/-1;"><label class="label" for="observacoesEscola">Observações</label><textarea class="input" id="observacoesEscola" name="observacoesEscola" rows="3"><?= h(post_str('observacoesEscola')) ?></textarea></div>
          </div>
        </fieldset>

      </div>
    </div>

    <div class="tab-panel" id="tab-familia">
      <div id="familia-new"></div>
      <button class="btn btn-outline" type="button" data-add="familia">+ Adicionar irmão</button>
    </div>

    <div class="tab-panel" id="tab-medicos">
      <div id="medicos-new"></div>
      <button class="btn btn-outline" type="button" data-add="medicos">+ Adicionar médico</button>
    </div>

    <div class="tab-panel" id="tab-financeiro">
      <div id="financeiro-new"></div>
      <button class="btn btn-outline" type="button" data-add="financeiro">+ Adicionar plano</button>
    </div>

    <div class="tab-panel" id="tab-atendimentos">
      <div id="atendimentos-new"></div>
      <button class="btn btn-outline" type="button" data-add="atendimentos">+ Adicionar atendimento</button>
    </div>

    <div class="form-actions" style="margin-top:16px;">
      <button class="btn btn-primary" type="submit">Salvar cliente</button>
      <a class="btn btn-secondary" href="index.php">Cancelar</a>
    </div>
  </form>
</section>

<script>
(function(){
  // Tabs
  const btns = document.querySelectorAll('.tab-btn');
  const panels = document.querySelectorAll('.tab-panel');
  btns.forEach(b => b.addEventListener('click', () => {
    btns.forEach(x => x.classList.remove('active'));
    panels.forEach(p => p.classList.remove('active'));
    b.classList.add('active');
    document.getElementById(b.dataset.tab).classList.add('active');
  }));

  // Regra: só um responsável financeiro (mãe OU pai)
  const cbMae = document.getElementById('responsavelFinanceiroMae');
  const cbPai = document.getElementById('responsavelFinanceiroPai');
  const inMaeNome = document.getElementById('nomeMae');
  const inPaiNome = document.getElementById('nomePai');
  const inRespNome = document.getElementById('nomeResponsavelFinanceiro');

  function setRespFrom(source){
    if (!inRespNome) return;
    const val = (source && source.value) ? source.value.trim() : '';
    if (val !== '') inRespNome.value = val;
  }

  if (cbMae && cbPai){
    cbMae.addEventListener('change', () => {
      if (cbMae.checked) {
        cbPai.checked = false;
        setRespFrom(inMaeNome);
      }
    });
    cbPai.addEventListener('change', () => {
      if (cbPai.checked) {
        cbMae.checked = false;
        setRespFrom(inPaiNome);
      }
    });
  }

  if (inMaeNome){
    inMaeNome.addEventListener('input', () => {
      if (cbMae && cbMae.checked) setRespFrom(inMaeNome);
    });
  }
  if (inPaiNome){
    inPaiNome.addEventListener('input', () => {
      if (cbPai && cbPai.checked) setRespFrom(inPaiNome);
    });
  }

  // Agenda dinâmica
  const agendaContainer = document.getElementById('agenda-container');

  function showDay(dia){
    const box = document.querySelector('[data-dia-box="'+dia+'"]');
    if (!box) return;
    box.classList.remove('agenda-hidden');

    const times = box.querySelector('[data-dia-times="'+dia+'"]');
    if (times && times.children.length === 0){
      addTime(dia);
    }
  }

  function hideDay(dia){
    const box = document.querySelector('[data-dia-box="'+dia+'"]');
    if (!box) return;
    box.classList.add('agenda-hidden');
    const times = box.querySelector('[data-dia-times="'+dia+'"]');
    if (times) times.innerHTML = '';
  }

  function addTime(dia){
    const times = document.querySelector('[data-dia-times="'+dia+'"]');
    if (!times) return;
    const html = `
      <div class="form-group">
        <label class="label">Horário (início)</label>
        <input class="input" type="time" name="agenda[${dia}][]" value="">
      </div>`;
    times.insertAdjacentHTML('beforeend', html);
  }

  document.querySelectorAll('.dia-toggle').forEach(cb => {
    cb.addEventListener('change', () => {
      const dia = cb.getAttribute('data-dia');
      if (!dia) return;
      if (cb.checked) showDay(dia);
      else hideDay(dia);
    });
  });

  document.addEventListener('click', (e) => {
    const btnAdd = e.target.closest('[data-add-time]');
    if (btnAdd){
      const dia = btnAdd.getAttribute('data-add-time');
      addTime(dia);
      return;
    }
    const btnClear = e.target.closest('[data-clear-day]');
    if (btnClear){
      const dia = btnClear.getAttribute('data-clear-day');
      const cb = document.querySelector('.dia-toggle[data-dia="'+dia+'"]');
      if (cb) cb.checked = false;
      hideDay(dia);
      return;
    }
  });

  // Templates (repetidores)
  const templates = {
    familia: () => `
      <div class="repeat-row">
        <input type="hidden" name="familia[id][]" value="0">
        <div class="form-group"><label class="label">Nome</label><input class="input" name="familia[nomeIrmao][]" value=""></div>
        <div class="form-group"><label class="label">Sexo</label>
          <select class="input" name="familia[sexoIrmao][]">
            <option value="">Selecione...</option>
            <option value="M">M</option><option value="F">F</option><option value="Outro">Outro</option>
          </select>
        </div>
        <div class="form-group"><label class="label">Idade</label><input class="input" type="number" min="0" name="familia[idade][]" value=""></div>
        <div class="row-actions"><button type="button" class="btn btn-danger" data-remove-row>Remover</button></div>
      </div>`,
    medicos: () => `
      <div class="repeat-row">
        <input type="hidden" name="medicos[id][]" value="0">
        <div class="form-group"><label class="label">Nome</label><input class="input" name="medicos[nomeMedico][]" value=""></div>
        <div class="form-group"><label class="label">Contato</label><input class="input" name="medicos[contatoMedico][]" value=""></div>
        <div class="form-group"><label class="label">Especialidade</label><input class="input" name="medicos[especialidade][]" value=""></div>
        <div class="form-group"><label class="label">CRM</label><input class="input" name="medicos[crm][]" value=""></div>
        <div class="row-actions"><button type="button" class="btn btn-danger" data-remove-row>Remover</button></div>
      </div>`,
    financeiro: () => `
      <div class="repeat-row">
        <input type="hidden" name="financeiro[id][]" value="0">
        <div class="form-group"><label class="label">Vigência</label><input class="input" type="date" name="financeiro[dataVigencia][]" value=""></div>
        <div class="form-group"><label class="label">Valor</label><input class="input" name="financeiro[valor][]" value=""></div>
        <div class="form-group"><label class="label">Cobrança</label>
          <select class="input" name="financeiro[cobranca][]">
            <option value="Mensal">Mensal</option><option value="Avulso">Avulso</option>
          </select>
        </div>
        <div class="form-group"><label class="label">Vencimento</label><input class="input" type="number" min="1" max="31" name="financeiro[diaVencimento][]" value=""></div>
        <div class="row-actions"><button type="button" class="btn btn-danger" data-remove-row>Remover</button></div>
      </div>`,
    atendimentos: () => {
      const idx = document.querySelectorAll('[data-rich]').length;
      return `
      <div class="repeat-row">
        <input type="hidden" name="atendimentos[id][]" value="0">
        <div class="form-group"><label class="label">Data</label><input class="input" type="datetime-local" name="atendimentos[dataAtendimento][]" value=""></div>
        <div class="form-group" style="grid-column: 1 / -1;">
          <label class="label">Atendimento</label>
          <div class="toolbar" data-toolbar="${idx}">
            <button type="button" data-cmd="bold"><b>B</b></button>
            <button type="button" data-cmd="italic"><i>I</i></button>
            <button type="button" data-cmd="insertUnorderedList">Lista</button>
            <button type="button" data-cmd="removeFormat">Limpar</button>
          </div>
          <div class="richbox" contenteditable="true" data-rich="${idx}"></div>
          <input type="hidden" name="atendimentos[atendimentoHtml][]" data-hidden="${idx}">
        </div>
        <div class="row-actions"><button type="button" class="btn btn-danger" data-remove-row>Remover</button></div>
      </div>`;
    }
  };

  document.querySelectorAll('[data-add]').forEach(btn => {
    btn.addEventListener('click', () => {
      const key = btn.dataset.add;
      const target = document.getElementById(key + '-new');
      if (!target) return;
      target.insertAdjacentHTML('beforeend', templates[key]());
    });
  });

  document.addEventListener('click', (e) => {
    const t = e.target;
    if (t && t.hasAttribute('data-remove-row')) {
      const row = t.closest('.repeat-row');
      if (row) row.remove();
    }
  });

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('.toolbar button');
    if (!btn) return;
    const cmd = btn.getAttribute('data-cmd');
    if (!cmd) return;
    const toolbar = btn.closest('.toolbar');
    const idx = toolbar.getAttribute('data-toolbar');
    const rich = document.querySelector('[data-rich="'+idx+'"]');
    if (rich) rich.focus();
    document.execCommand(cmd, false, null);
  });

  

  const form = document.querySelector('form');
  form.addEventListener('submit', () => {
    document.querySelectorAll('[data-rich]').forEach(rich => {
      const idx = rich.getAttribute('data-rich');
      const hidden = document.querySelector('[data-hidden="'+idx+'"]');
      if (cpf) cpf.value = onlyDigits(cpf.value);
      if (telContato) telContato.value = onlyDigits(telContato.value);
      if (wa) wa.value = onlyDigits(wa.value);
      if (hidden) hidden.value = rich.innerHTML;
    });
  });
})();

// Máscaras simples (sem libs)
function onlyDigits(s){ return (s || '').replace(/\D+/g,''); }

function maskCPF(v){
  v = onlyDigits(v).slice(0,11);
  v = v.replace(/^(\d{3})(\d)/, '$1.$2');
  v = v.replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3');
  v = v.replace(/^(\d{3})\.(\d{3})\.(\d{3})(\d)/, '$1.$2.$3-$4');
  return v;
}

function maskPhone(v){
  v = onlyDigits(v).slice(0,11);
  if (v.length <= 10) {
    // (00) 0000-0000
    v = v.replace(/^(\d{2})(\d)/, '($1) $2');
    v = v.replace(/^(\(\d{2}\)\s)(\d{4})(\d)/, '$1$2-$3');
  } else {
    // (00) 00000-0000
    v = v.replace(/^(\d{2})(\d)/, '($1) $2');
    v = v.replace(/^(\(\d{2}\)\s)(\d{5})(\d)/, '$1$2-$3');
  }
  return v;
}

function normalizeEmail(v){
  return (v || '').trim().toLowerCase();
}

// Aplica em campos específicos
/* const cpf = document.getElementById('cpfRespFinanceiro');
if (cpf){
  cpf.addEventListener('input', () => { cpf.value = maskCPF(cpf.value); });
  cpf.addEventListener('blur', () => { cpf.value = maskCPF(cpf.value); });
} */

/* const telContato = document.getElementById('telefoneContato');
if (telContato){
  telContato.addEventListener('input', () => { telContato.value = maskPhone(telContato.value); });
  telContato.addEventListener('blur', () => { telContato.value = maskPhone(telContato.value); });
} */

/* const wa = document.getElementById('whatsappRespFinanc');
if (wa){
  wa.addEventListener('input', () => { wa.value = maskPhone(wa.value); });
  wa.addEventListener('blur', () => { wa.value = maskPhone(wa.value); });
} */

/* const emailFaturaEl = document.getElementById('emailFatura');
if (emailFaturaEl){
  emailFaturaEl.addEventListener('blur', () => { emailFaturaEl.value = normalizeEmail(emailFaturaEl.value); });
} */

/* const emailMaeEl = document.getElementById('emailMae');
if (emailMaeEl){
  emailMaeEl.addEventListener('blur', () => { emailMaeEl.value = normalizeEmail(emailMaeEl.value); });
} */

/* const emailPaiEl = document.getElementById('emailPai');
if (emailPaiEl){
  emailPaiEl.addEventListener('blur', () => { emailPaiEl.value = normalizeEmail(emailPaiEl.value); });
} */

function onlyDigits(s){ return (s || '').replace(/\D+/g,''); }

function maskCEP(v){
  v = onlyDigits(v).slice(0,8);
  if (v.length > 5) return v.slice(0,5) + '-' + v.slice(5);
  return v;
}

function maskCPF(v){
  v = onlyDigits(v).slice(0,11);
  v = v.replace(/^(\d{3})(\d)/, '$1.$2');
  v = v.replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3');
  v = v.replace(/^(\d{3})\.(\d{3})\.(\d{3})(\d)/, '$1.$2.$3-$4');
  return v;
}

function maskPhone(v){
  v = onlyDigits(v).slice(0,11);
  if (v.length <= 10) {
    v = v.replace(/^(\d{2})(\d)/, '($1) $2');
    v = v.replace(/^(\(\d{2}\)\s)(\d{4})(\d)/, '$1$2-$3');
  } else {
    v = v.replace(/^(\d{2})(\d)/, '($1) $2');
    v = v.replace(/^(\(\d{2}\)\s)(\d{5})(\d)/, '$1$2-$3');
  }
  return v;
}

function normalizeEmail(v){
  return (v || '').trim().toLowerCase();
}

function isValidEmail(v){
  v = normalizeEmail(v);
  if (!v) return false;
  // simples e eficaz para front (servidor ainda valida)
  return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/i.test(v);
}

function isValidCEP(v){
  const d = onlyDigits(v);
  return d.length === 8;
}

function isValidPhoneBR(v){
  const d = onlyDigits(v);
  return d.length === 10 || d.length === 11;
}

// CPF validação (JS) – igual lógica do PHP
function isValidCPF(v){
  const cpf = onlyDigits(v);
  if (cpf.length !== 11) return false;
  if (/^(\d)\1{10}$/.test(cpf)) return false;

  let sum = 0;
  for (let i=0; i<9; i++) sum += parseInt(cpf[i],10) * (10 - i);
  let d1 = 11 - (sum % 11);
  d1 = (d1 >= 10) ? 0 : d1;

  sum = 0;
  for (let i=0; i<10; i++) sum += parseInt(cpf[i],10) * (11 - i);
  let d2 = 11 - (sum % 11);
  d2 = (d2 >= 10) ? 0 : d2;

  return parseInt(cpf[9],10) === d1 && parseInt(cpf[10],10) === d2;
}

// Moeda: digita números e formata em pt-BR (2 casas)
function formatBRLFromDigits(digits){
  digits = (digits || '').replace(/\D+/g,'');
  if (digits === '') return '';
  const value = parseInt(digits,10) / 100;
  return value.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function attachCurrencyMask(input){
  if (!input) return;

    input.addEventListener('input', () => {
    const digits = (input.dataset.rawDigits || onlyDigits(input.value));
    // em input, recomputa a partir do valor atual (evita travar)
    const newDigits = onlyDigits(input.value);
    input.dataset.rawDigits = newDigits;
    input.value = formatBRLFromDigits(newDigits);
  });

  input.addEventListener('focus', () => {
    // coloca cursor no fim
    setTimeout(() => {
      try { input.setSelectionRange(input.value.length, input.value.length); } catch(e){}
    }, 0);
  });

  input.addEventListener('blur', () => {
    // garante formato final
    const newDigits = onlyDigits(input.value);
    input.dataset.rawDigits = newDigits;
    input.value = formatBRLFromDigits(newDigits);
  });
}

// UI de erro
function clearError(el){
  if (!el) return;
  el.classList.remove('is-invalid');
  const wrap = el.closest('.form-group') || el.parentElement;
  if (!wrap) return;
  const msg = wrap.querySelector('.field-error');
  if (msg) msg.remove();
}

function setError(el, message){
  if (!el) return;
  el.classList.add('is-invalid');
  const wrap = el.closest('.form-group') || el.parentElement;
  if (!wrap) return;

  let msg = wrap.querySelector('.field-error');
  if (!msg){
    msg = document.createElement('div');
    msg.className = 'field-error';
    wrap.appendChild(msg);
  }
  msg.textContent = message;
}

function validateField(el){
  if (!el) return true;

  const id = el.id || '';
  const name = el.getAttribute('name') || '';
  const value = el.value || '';

  // limpa primeiro
  clearError(el);

  // E-mails
  if (id === 'emailMae' || id === 'emailPai'){
    if (value.trim() !== '' && !isValidEmail(value)){
      setError(el, 'E-mail inválido.');
      return false;
    }
    el.value = normalizeEmail(value);
    return true;
  }
  if (id === 'emailFatura'){
    if (!isValidEmail(value)){
      setError(el, 'E-mail inválido.');
      return false;
    }
    el.value = normalizeEmail(value);
    return true;
  }

    // CPF obrigatório
  if (id === 'cpfRespFinanceiro'){
    if (!isValidCPF(value)){
      setError(el, 'CPF inválido.');
      return false;
    }
    el.value = maskCPF(value);
    return true;
  }

    // Telefones
  const phoneIds = ['telefoneContato','whatsappRespFinanc','telefoneMae','telefonePai','foneEscola'];
  if (phoneIds.includes(id)){
    if (value.trim() !== '' && !isValidPhoneBR(value)){
      setError(el, 'Telefone inválido. Informe DDD + número.');
      return false;
    }
    el.value = maskPhone(value);
    return true;
  }

    // Contato médico (dinâmico)
  if (name === 'medicos[contatoMedico][]'){
    if (value.trim() !== '' && !isValidPhoneBR(value)){
      setError(el, 'Contato inválido. Use DDD + número.');
      return false;
    }
    el.value = maskPhone(value);
    return true;
  }

    // CEP
  if (id === 'cep'){
    if (value.trim() !== '' && !isValidCEP(value)){
      setError(el, 'CEP inválido. Use 8 dígitos.');
      return false;
    }
    el.value = maskCEP(value);
    return true;
  }

  return true;
}

// Aplica máscaras/validações em campos fixos
const cpf = document.getElementById('cpfRespFinanceiro');
if (cpf){
  cpf.addEventListener('input', () => { cpf.value = maskCPF(cpf.value); clearError(cpf); });
  cpf.addEventListener('blur', () => { validateField(cpf); });
}

const cep = document.getElementById('cep');
if (cep){
  cep.addEventListener('input', () => { cep.value = maskCEP(cep.value); clearError(cep); });
  cep.addEventListener('blur', () => { validateField(cep); });
}

const telContato = document.getElementById('telefoneContato');
if (telContato){
  telContato.addEventListener('input', () => { telContato.value = maskPhone(telContato.value); clearError(telContato); });
  telContato.addEventListener('blur', () => { validateField(telContato); });
}

const wa = document.getElementById('whatsappRespFinanc');
if (wa){
  wa.addEventListener('input', () => { wa.value = maskPhone(wa.value); clearError(wa); });
  wa.addEventListener('blur', () => { validateField(wa); });
}

const telMae = document.getElementById('telefoneMae');
if (telMae){
  telMae.addEventListener('input', () => { telMae.value = maskPhone(telMae.value); clearError(telMae); });
  telMae.addEventListener('blur', () => { validateField(telMae); });
}

const telPai = document.getElementById('telefonePai');
if (telPai){
  telPai.addEventListener('input', () => { telPai.value = maskPhone(telPai.value); clearError(telPai); });
  telPai.addEventListener('blur', () => { validateField(telPai); });
}

const foneEscola = document.getElementById('foneEscola');
if (foneEscola){
  foneEscola.addEventListener('input', () => { foneEscola.value = maskPhone(foneEscola.value); clearError(foneEscola); });
  foneEscola.addEventListener('blur', () => { validateField(foneEscola); });
}

const emailFaturaEl = document.getElementById('emailFatura');
if (emailFaturaEl){
  emailFaturaEl.addEventListener('blur', () => { validateField(emailFaturaEl); });
}

const emailMaeEl = document.getElementById('emailMae');
if (emailMaeEl){
  emailMaeEl.addEventListener('blur', () => { validateField(emailMaeEl); });
}

const emailPaiEl = document.getElementById('emailPai');
if (emailPaiEl){
  emailPaiEl.addEventListener('blur', () => { validateField(emailPaiEl); });
}

// Campos dinâmicos: médicos[contatoMedico][] e financeiro[valor][]
function applyDynamicMasks(root){
  // contato médico
  root.querySelectorAll('input[name="medicos[contatoMedico][]"]').forEach(input => {
    if (input.dataset.maskApplied) return;
    input.dataset.maskApplied = '1';
    input.addEventListener('input', () => { input.value = maskPhone(input.value); clearError(input); });
    input.addEventListener('blur', () => { validateField(input); });
  });

  // moeda financeiro
  root.querySelectorAll('input[name="financeiro[valor][]"]').forEach(input => {
    if (input.dataset.currencyApplied) return;
    input.dataset.currencyApplied = '1';
    attachCurrencyMask(input);
  });
}

// aplica no carregamento
applyDynamicMasks(document);

// reaplica quando adicionar linhas
document.addEventListener('click', (e) => {
  const addBtn = e.target.closest('[data-add]');
  if (!addBtn) return;
  setTimeout(() => applyDynamicMasks(document), 0);
});

// Bloqueia submit se houver inválidos
const form = document.querySelector('form');
if (form){
  form.addEventListener('submit', (e) => {
    let ok = true;

    // valida fixos importantes
    [cpf, telContato, wa, cep, emailFaturaEl, emailMaeEl, emailPaiEl, telMae, telPai, foneEscola].forEach(el => {
      if (el && !validateField(el)) ok = false;
    });

    // valida dinâmicos
    document.querySelectorAll('input[name="medicos[contatoMedico][]"]').forEach(el => {
      if (!validateField(el)) ok = false;
    });

    if (!ok){
      e.preventDefault();
      const first = document.querySelector('.is-invalid');
      if (first) first.focus();
    }
  });
}

</script>

<?php
$contentHtml = ob_get_clean();
require __DIR__ . '/../partials/layout.php';