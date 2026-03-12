<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

/**
 * Busca um paciente por ID
 */
function db_paciente_por_id(int $id): ?array {
  $stmt = pdo()->prepare("SELECT * FROM pacientes WHERE id = :id LIMIT 1");
  $stmt->execute([':id' => $id]);
  return $stmt->fetch() ?: null;
}

/**
 * Lista pacientes com paginação
 */
function db_listar_pacientes(int $pagina = 1, int $porPagina = 20): array {
  $offset = ($pagina - 1) * $porPagina;
  
  $stmt = pdo()->prepare("
    SELECT id, nomePaciente, dataNascimento, status, dataCadastro
    FROM pacientes
    ORDER BY dataCadastro DESC
    LIMIT :limit OFFSET :offset
  ");
  $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
  $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
  $stmt->execute();
  
  return $stmt->fetchAll();
}

/**
 * Conta total de pacientes
 */
function db_contar_pacientes(): int {
  $stmt = pdo()->query("SELECT COUNT(*) as total FROM pacientes");
  return (int)($stmt->fetch()['total'] ?? 0);
}

/**
 * Insere novo paciente
 */
function db_criar_paciente(array $dados): int {
  $sql = "
    INSERT INTO pacientes (
      nomePaciente, dataNascimento, sexo, naturalidade, diagnosticoClinico,
      rua, numero, cep, bairro, complemento, cidade, uf, telefoneContato,
      status, documento, nomeMae, dataNascMae, profissaoMae, telefoneMae, emailMae,
      responsavelFinanceiroMae, nomePai, dataNascPai, profissaoPai, telefonePai, emailPai,
      responsavelFinanceiroPai, estadoCivilPais, qtdePessoasVivemNaCasa, situacaoFamiliar,
      nomeResponsavelFinanceiro, cpfRespFinanceiro, whatsappRespFinanc, emailFatura,
      observacoesFinanceiro, possuiAlergias, alergias, medicacao, outrasTerapias,
      encaminhamentoPara, nomeEscola, foneEscola, turma, turno, coordenadorPedagogico,
      professor, professorAuxiliar, observacoesEscola, horarioAtendimento, diasSemana, foto
    ) VALUES (
      :nomePaciente, :dataNascimento, :sexo, :naturalidade, :diagnosticoClinico,
      :rua, :numero, :cep, :bairro, :complemento, :cidade, :uf, :telefoneContato,
      :status, :documento, :nomeMae, :dataNascMae, :profissaoMae, :telefoneMae, :emailMae,
      :responsavelFinanceiroMae, :nomePai, :dataNascPai, :profissaoPai, :telefonePai, :emailPai,
      :responsavelFinanceiroPai, :estadoCivilPais, :qtdePessoasVivemNaCasa, :situacaoFamiliar,
      :nomeResponsavelFinanceiro, :cpfRespFinanceiro, :whatsappRespFinanc, :emailFatura,
      :observacoesFinanceiro, :possuiAlergias, :alergias, :medicacao, :outrasTerapias,
      :encaminhamentoPara, :nomeEscola, :foneEscola, :turma, :turno, :coordenadorPedagogico,
      :professor, :professorAuxiliar, :observacoesEscola, :horarioAtendimento, :diasSemana, :foto
    )
  ";
  
  $stmt = pdo()->prepare($sql);
  $stmt->execute($dados);
  
  return (int)pdo()->lastInsertId();
}

/**
 * Atualiza paciente
 */
function db_atualizar_paciente(int $id, array $dados): bool {
  $campos = [];
  $valores = [':id' => $id];
  
  foreach ($dados as $chave => $valor) {
    $campos[] = "$chave = :$chave";
    $valores[":$chave"] = $valor;
  }
  
  $sql = "UPDATE pacientes SET " . implode(', ', $campos) . " WHERE id = :id";
  $stmt = pdo()->prepare($sql);
  
  return $stmt->execute($valores);
}

/**
 * Deleta paciente (soft delete: inativa)
 */
function db_deletar_paciente(int $id): bool {
  return db_atualizar_paciente($id, ['status' => 'Inativo']);
}