<?php
declare(strict_types=1);

$extraCss = ['assets/visualizar-cliente.css'];

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
auth_require();

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

function v(array $a, string $k, string $fallback = '-'): string {
    if (!array_key_exists($k, $a)) return $fallback;
    $val = trim((string)$a[$k]);
    return $val === '' ? $fallback : $val;
}

function fmt_date(?string $date, string $fallback = '-'): string {
    $date = trim((string)$date);
    if ($date === '') return $fallback;
    $ts = strtotime($date);
    if (!$ts) return $fallback;
    return date('d/m/Y', $ts);
}

function fmt_datetime(?string $date, string $fallback = '-'): string {
    $date = trim((string)$date);
    if ($date === '') return $fallback;
    $ts = strtotime($date);
    if (!$ts) return $fallback;
    return date('d/m/Y H:i', $ts);
}

function get_foto_url(?string $path): string {
    $path = trim((string)$path);
    if ($path === '') return '';
    $pathNormalizado = str_replace(chr(92), '/', $path);
    $nomeArquivo = basename($pathNormalizado);
    return base_url('uploads/' . $nomeArquivo);
}

function dia_extenso_para_sigla(string $k): string {
    $map = ['seg'=>'Seg','ter'=>'Ter','qua'=>'Qua','qui'=>'Qui','sex'=>'Sex','sab'=>'Sáb','dom'=>'Dom'];
    return $map[$k] ?? strtoupper($k);
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { header('Location: index.php'); exit; }

$stmt = pdo()->prepare("SELECT * FROM pacientes WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $id]);
$paciente = $stmt->fetch();
if (!$paciente) { header('Location: index.php'); exit; }

$status = trim((string)($paciente['status'] ?? ''));
$statusClass = ($status === 'Ativo') ? 'badge-success' : 'badge-danger';

// Idade
$idadeTexto = '-';
if (!empty($paciente['dataNascimento'])) {
    $nasc = new DateTime((string)$paciente['dataNascimento']);
    $hoje = new DateTime();
    $diff = $hoje->diff($nasc);
    $idadeTexto = "{$diff->y}a, {$diff->m}m, {$diff->d}d";
}

// Agenda (nova tabela) — só exibe se Ativo
$agendaLinhas = [];
if ($status === 'Ativo') {
    try {
        $stmtAg = pdo()->prepare("
            SELECT diaSemana, horaInicio
            FROM paciente_agenda
            WHERE idPaciente = :id
            ORDER BY FIELD(diaSemana,'seg','ter','qua','qui','sex','sab','dom'), horaInicio
        ");
        $stmtAg->execute([':id' => $id]);
        $rows = $stmtAg->fetchAll();

        $porDia = [];
        foreach ($rows as $r) {
            $dia = (string)($r['diaSemana'] ?? '');
            $hora = (string)($r['horaInicio'] ?? '');
            if ($dia === '' || $hora === '') continue;
            $porDia[$dia][] = substr($hora, 0, 5);
        }
        foreach ($porDia as $dia => $horas) {
            $horas = array_values(array_unique($horas));
            $agendaLinhas[] = dia_extenso_para_sigla($dia) . ' - ' . implode(' / ', $horas);
        }
    } catch (Throwable $e) {
        $agendaLinhas = [];
    }
}
$agendaTexto = $agendaLinhas ? implode(' • ', $agendaLinhas) : '-';

// Último atendimento
$stmt = pdo()->prepare("SELECT dataAtendimento FROM atendimentos WHERE idPaciente = :id ORDER BY dataAtendimento DESC, id DESC LIMIT 1");
$stmt->execute([':id' => $id]);
$ultimoAt = $stmt->fetchColumn();
$ultimoAtTexto = $ultimoAt ? fmt_datetime((string)$ultimoAt) : '-';

// Relacionados
$stmt = pdo()->prepare("SELECT * FROM familia WHERE idPaciente = :id ORDER BY id DESC");
$stmt->execute([':id' => $id]);
$familia = $stmt->fetchAll();

$stmt = pdo()->prepare("SELECT * FROM medicos WHERE idPaciente = :id ORDER BY id DESC");
$stmt->execute([':id' => $id]);
$medicos = $stmt->fetchAll();

$stmt = pdo()->prepare("SELECT * FROM financeiro WHERE idPaciente = :id ORDER BY dataVigencia DESC, id DESC");
$stmt->execute([':id' => $id]);
$financeiro = $stmt->fetchAll();

$stmt = pdo()->prepare("SELECT * FROM atendimentos WHERE idPaciente = :id ORDER BY dataAtendimento DESC, id DESC");
$stmt->execute([':id' => $id]);
$atendimentos = $stmt->fetchAll();

$pageTitle = 'Visualizar Cliente';
$activeKey = 'clientes';

// Agenda - URLs
$nomePaciente = trim((string)($paciente['nomePaciente'] ?? ''));

$urlAgendaRecorrencia = base_url('agenda/index.php')
  . '?paciente=' . urlencode((string)$id)
  . '&nome=' . urlencode($nomePaciente)
  . '&modo=recorrencia'
  . '&origem=visualizar';

$urlAgendaAvulso = base_url('agenda/index.php')
  . '?paciente=' . urlencode((string)$id)
  . '&nome=' . urlencode($nomePaciente)
  . '&modo=avulso'
  . '&origem=visualizar';

// Histórico de agendamentos do paciente (para a nova aba)
$stmtAgHist = pdo()->prepare("
  SELECT
    o.id,
    o.data,
    o.horaInicio,
    s.nome AS statusNome,
    s.cobrar AS statusCobrar
  FROM agenda_ocorrencias o
  LEFT JOIN agenda_status s ON s.id = o.idStatus
  WHERE o.idPaciente = :p
  ORDER BY o.data DESC, o.horaInicio DESC, o.id DESC
  LIMIT 300
");
$stmtAgHist->execute([':p' => $id]);
$agendamentosHist = $stmtAgHist->fetchAll();

ob_start();
?>

<section class="card patient-hero">
    <?php $fotoUrl = get_foto_url($paciente['foto'] ?? ''); ?>

    <div class="hero-photo">
        <?php if ($fotoUrl): ?>
            <img src="<?= h($fotoUrl) ?>" alt="Foto" class="hero-avatar">
        <?php else: ?>
            <div class="hero-avatar hero-avatar--placeholder">
                <?= strtoupper(mb_substr(trim((string)$paciente['nomePaciente']), 0, 1, 'UTF-8')) ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="patient-hero-top">
        <div class="hero-title-wrap">
            <h2 class="hero-title"><?= h(v($paciente, 'nomePaciente')) ?></h2>

            <div class="hero-inline-chips">
                <div class="chip"><strong>Telefone</strong> <span><?= h(v($paciente, 'telefoneContato')) ?></span></div>

                <?php if ($status === 'Ativo'): ?>
                    <div class="chip"><strong>Dia(s) - Hora</strong> <span><?= h($agendaTexto) ?></span></div>
                <?php endif; ?>

                <div class="chip">
                    <strong>Status</strong>
                    <span class="badge <?= h($statusClass) ?>"><?= h($status !== '' ? $status : 'N/A') ?></span>
                </div>
            </div>
        </div>

        <div class="patient-actions">
            <a class="btn btn-primary" href="criar.php">Novo Cliente</a>
            <a class="btn btn-warning" href="editar.php?id=<?= $id ?>">Editar</a>
            <a class="btn btn-secondary" href="<?= h($urlAgendaRecorrencia) ?>">Agendamentos</a>
            <!-- <a class="btn btn-secondary" href="index.php">Voltar</a> -->
            <!-- <a href="<?= isset($_SERVER['HTTP_REFERER']) ? h($_SERVER['HTTP_REFERER']) : 'index.php' ?>" class="btn btn-secondary">Voltar</a> -->
            
            <?php
            // Detecta a página de origem
            $from = (string)($_GET['from'] ?? '');
            $referer = (string)($_SERVER['HTTP_REFERER'] ?? '');

            // Prioridade: parâmetro from > referer > index.php
            if ($from !== '') {
            $voltarUrl = $from;
            } elseif ($referer !== '' && str_contains($referer, 'agenda/index.php')) {
            $voltarUrl = $referer;
            } else {
            $voltarUrl = 'index.php';
            }
            ?>
            <a href="<?= h($voltarUrl) ?>" class="btn btn-secondary">Voltar</a>      
        </div>
    </div>

    <div class="hero-chips">
        <div class="chip"><strong>Idade</strong> <span><?= h($idadeTexto) ?></span></div>
        <div class="chip"><strong>Sexo</strong> <span><?= h(v($paciente, 'sexo')) ?></span></div>
        <div class="chip"><strong>Data cadastro</strong> <span><?= h(fmt_date((string)($paciente['dataCadastro'] ?? ''))) ?></span></div>
        <div class="chip"><strong>Último atendimento</strong> <span><?= h($ultimoAtTexto) ?></span></div>
    </div>
</section>

<section class="card">
    <div class="tabs" role="tablist">
        <button class="tab-btn active" type="button" data-tab="tab-basico">Informações Básicas</button>
        <button class="tab-btn" type="button" data-tab="tab-familia">Família</button>
        <button class="tab-btn" type="button" data-tab="tab-escola">Escola</button>
        <button class="tab-btn" type="button" data-tab="tab-saude">Saúde</button>
        <button class="tab-btn" type="button" data-tab="tab-financeiro">Financeiro</button>
        <button class="tab-btn" type="button" data-tab="tab-atendimentos">Atendimentos</button>
        <button class="tab-btn" type="button" data-tab="tab-agendamentos">Agendamentos</button>
    </div>

    <div class="tab-panel active" id="tab-basico">
        <div class="patient-info-grid">
            <div class="info-section">
                <h3>Informações Básicas</h3>
                <dl class="dl-2col">
                    <dt>Data nascimento</dt><dd><?= h(fmt_date((string)($paciente['dataNascimento'] ?? ''))) ?></dd>
                    <dt>Documento</dt><dd><?= h(v($paciente, 'documento')) ?></dd>
                    <dt>Naturalidade</dt><dd><?= h(v($paciente, 'naturalidade')) ?></dd>
                    <dt>Data atualização</dt><dd><?= h(fmt_datetime((string)($paciente['dataAtualizacao'] ?? ''))) ?></dd>
                </dl>
            </div>

            <div class="info-section">
                <h3>Endereço</h3>
                <dl class="dl-2col">
                    <dt>Rua</dt><dd><?= h(v($paciente,'rua')) ?></dd>
                    <dt>Número</dt><dd><?= h(v($paciente,'numero','S/N')) ?></dd>
                    <dt>CEP</dt><dd><?= h(v($paciente,'cep')) ?></dd>
                    <dt>Bairro</dt><dd><?= h(v($paciente,'bairro')) ?></dd>
                    <dt>Cidade</dt><dd><?= h(v($paciente,'cidade')) ?></dd>
                    <dt>UF</dt><dd><?= h(v($paciente,'uf')) ?></dd>
                    <dt>Complemento</dt><dd><?= h(v($paciente,'complemento')) ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="tab-panel" id="tab-familia">
        <div class="patient-info-grid">
            <div class="info-section">
                <h3>Dados Pai</h3>
                <dl class="dl-2col">
                    <dt>Nome</dt><dd><?= h(v($paciente,'nomePai')) ?></dd>
                    <dt>Nascimento</dt><dd><?= h(fmt_date((string)($paciente['dataNascPai'] ?? ''))) ?></dd>
                    <dt>Profissão</dt><dd><?= h(v($paciente,'profissaoPai')) ?></dd>
                    <dt>Telefone</dt><dd><?= h(v($paciente,'telefonePai')) ?></dd>
                    <dt>E-mail</dt><dd><?= h(v($paciente,'emailPai')) ?></dd>
                    <dt>Resp. financeiro</dt><dd><?= !empty($paciente['responsavelFinanceiroPai']) ? 'Sim' : 'Não' ?></dd>
                </dl>
            </div>

            <div class="info-section">
                <h3>Dados Mãe</h3>
                <dl class="dl-2col">
                    <dt>Nome</dt><dd><?= h(v($paciente,'nomeMae')) ?></dd>
                    <dt>Nascimento</dt><dd><?= h(fmt_date((string)($paciente['dataNascMae'] ?? ''))) ?></dd>
                    <dt>Profissão</dt><dd><?= h(v($paciente,'profissaoMae')) ?></dd>
                    <dt>Telefone</dt><dd><?= h(v($paciente,'telefoneMae')) ?></dd>
                    <dt>E-mail</dt><dd><?= h(v($paciente,'emailMae')) ?></dd>
                    <dt>Resp. financeiro</dt><dd><?= !empty($paciente['responsavelFinanceiroMae']) ? 'Sim' : 'Não' ?></dd>
                </dl>
            </div>

            <div class="info-section">
                <h3>Situação Familiar</h3>
                <dl class="dl-2col">
                    <dt>Estado civil dos pais</dt><dd><?= h(v($paciente,'estadoCivilPais')) ?></dd>
                    <dt>Pessoas na casa</dt><dd><?= h(v($paciente,'qtdePessoasVivemNaCasa')) ?></dd>
                    <dt>Situação familiar</dt><dd><?= h(v($paciente,'situacaoFamiliar')) ?></dd>
                </dl>
            </div>

            <div class="info-section">
                <h3>Irmãos</h3>
                <?php if (!$familia): ?>
                    <p>Sem registros.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table-mini">
                            <thead>
                                <tr>
                                    <th>Nome</th>
                                    <th>Idade</th>
                                    <th>Sexo</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($familia as $f): ?>
                                    <tr>
                                        <td class="cell-wrap"><?= h((string)$f['nomeIrmao']) ?></td>
                                        <td><?= h((string)($f['idade'] ?? '-')) ?></td>
                                        <td><?= h((string)($f['sexoIrmao'] ?? '-')) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="tab-panel" id="tab-escola">
        <div class="patient-info-grid">
            <div class="info-section">
                <h3>Escola</h3>
                <dl class="dl-2col">
                    <dt>Nome escola</dt><dd><?= h(v($paciente,'nomeEscola')) ?></dd>
                    <dt>Fone</dt><dd><?= h(v($paciente,'foneEscola')) ?></dd>
                    <dt>Observações</dt><dd><?= h(v($paciente,'observacoesEscola')) ?></dd>
                </dl>
            </div>

            <div class="info-section">
                <h3>Informações Complementares</h3>
                <dl class="dl-2col">
                    <dt>Turma</dt><dd><?= h(v($paciente,'turma')) ?></dd>
                    <dt>Turno</dt><dd><?= h(v($paciente,'turno')) ?></dd>
                    <dt>Coordenador</dt><dd><?= h(v($paciente,'coordenadorPedagogico')) ?></dd>
                    <dt>Professor(a)</dt><dd><?= h(v($paciente,'professor')) ?></dd>
                    <dt>Auxiliar</dt><dd><?= h(v($paciente,'professorAuxiliar')) ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="tab-panel" id="tab-saude">
        <div class="patient-info-grid">
            <div class="info-section">
                <h3>Saúde</h3>
                <dl class="dl-2col">
                    <dt>Alergias</dt><dd><?= h(v($paciente,'alergias')) ?></dd>
                    <dt>Medicação</dt><dd><?= h(v($paciente,'medicacao')) ?></dd>
                    <dt>Outras terapias</dt><dd><?= h(v($paciente,'outrasTerapias')) ?></dd>
                    <dt>Encaminhamento</dt><dd><?= h(v($paciente,'encaminhamentoPara')) ?></dd>
                </dl>
            </div>

            <div class="info-section">
                <h3>Médicos</h3>
                <?php if (!$medicos): ?>
                    <p>Sem registros.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table-mini">
                            <thead>
                                <tr>
                                    <th>Nome</th>
                                    <th>Contato</th>
                                    <th>Especialidade</th>
                                    <th>CRM</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($medicos as $m): ?>
                                    <tr>
                                        <td class="cell-wrap"><?= h((string)$m['nomeMedico']) ?></td>
                                        <td><?= h((string)($m['contatoMedico'] ?? '-')) ?></td>
                                        <td><?= h((string)($m['especialidade'] ?? '-')) ?></td>
                                        <td><?= h((string)($m['crm'] ?? '-')) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="tab-panel" id="tab-financeiro">
        <div class="patient-info-grid">
            <div class="info-section">
                <h3>Responsável Financeiro</h3>
                <dl class="dl-2col">
                    <dt>Nome</dt><dd><?= h(v($paciente,'nomeResponsavelFinanceiro')) ?></dd>
                    <dt>CPF</dt><dd><?= h(v($paciente,'cpfRespFinanceiro')) ?></dd>
                    <dt>WA</dt><dd><?= h(v($paciente,'whatsappRespFinanc')) ?></dd>
                    <dt>E-mail fatura</dt><dd><?= h(v($paciente,'emailFatura')) ?></dd>
                    <dt>Observações</dt><dd><?= h(v($paciente,'observacoesFinanceiro')) ?></dd>
                </dl>
            </div>

            <div class="info-section">
                <h3>Financeiro</h3>
                <?php if (!$financeiro): ?>
                    <p>Sem registros.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table-mini">
                            <thead>
                                <tr>
                                    <th>Vigência</th>
                                    <th>Valor</th>
                                    <th>Cobrança</th>
                                    <th>Vencimento</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($financeiro as $f): ?>
                                    <tr>
                                        <td><?= !empty($f['dataVigencia']) ? h(date('d/m/Y', strtotime((string)$f['dataVigencia']))) : '-' ?></td>
                                        <td>R$ <?= number_format((float)$f['valor'], 2, ',', '.') ?></td>
                                        <td><?= h((string)($f['cobranca'] ?? '-')) ?></td>
                                        <td><?= h((string)($f['diaVencimento'] ?? '-')) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <div class="info-section full-width">
                <h3>Faturas</h3>
                <p>Estas informações ainda não estão disponíveis. Serão exibidas após finalizarmos o módulo financeiro.</p>
            </div>
        </div>
    </div>

    <div class="tab-panel" id="tab-atendimentos">
        <?php if (!$atendimentos): ?>
            <p>Sem registros.</p>
        <?php else: ?>
            <div class="atendimentos-stack">
                <?php foreach ($atendimentos as $a): ?>
                    <div class="info-section full-width">
                        <h3><?= !empty($a['dataAtendimento']) ? h(date('d/m/Y H:i', strtotime((string)$a['dataAtendimento']))) : '-' ?></h3>
                        <div class="entry-body">
                            <?= (string)($a['atendimento'] ?? '') ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <div class="tab-panel" id="tab-agendamentos">
        <div class="patient-info-grid">
            <div class="info-section full-width">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
                    <h3 style="margin:0;">Agendamentos</h3>

                    <div style="display:flex;gap:10px;flex-wrap:wrap;">
                        <a class="btn btn-primary" href="<?= h($urlAgendaRecorrencia) ?>">AGENDAR (Recorrência)</a>
                        <a class="btn btn-secondary" href="<?= h($urlAgendaAvulso) ?>">Agendar (Avulso)</a>
                    </div>
                </div>

                <p style="margin-top:10px;color:#64748b;font-weight:700;">
                    Recorrência usa os dias/horários do cadastro. Pelo visualizar, o sistema não agenda em feriados/férias.
                </p>

                <?php if (!$agendamentosHist): ?>
                    <p>Sem agendamentos.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table-mini">
                            <thead>
                                <tr>
                                    <th>Data</th>
                                    <th>Hora</th>
                                    <th>Status</th>
                                    <th>Cobrar</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($agendamentosHist as $r): ?>
                                    <tr>
                                        <td><?= h(date('d/m/Y', strtotime((string)$r['data']))) ?></td>
                                        <td><?= h(substr((string)$r['horaInicio'], 0, 5)) ?></td>
                                        <td><?= h(trim((string)($r['statusNome'] ?? '')) ?: '-') ?></td>
                                        <td><?= h(trim((string)($r['statusCobrar'] ?? '')) ?: '-') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<script>
(function(){
  const btns = document.querySelectorAll('.tab-btn');
  const panels = document.querySelectorAll('.tab-panel');
  btns.forEach(b => b.addEventListener('click', () => {
    btns.forEach(x => x.classList.remove('active'));
    panels.forEach(p => p.classList.remove('active'));
    b.classList.add('active');
    document.getElementById(b.dataset.tab).classList.add('active');
  }));
})();
</script>

<?php
$contentHtml = ob_get_clean();
require __DIR__ . '/../partials/layout.php';