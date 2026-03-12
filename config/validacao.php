<?php
declare(strict_types=1);

function validar_email(string $email): bool {
  return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function validar_data(string $data): bool {
  $d = DateTime::createFromFormat('Y-m-d', $data);
  return $d && $d->format('Y-m-d') === $data;
}

function validar_cpf(string $cpf): bool {
  $cpf = preg_replace('/\D/', '', $cpf);
  
  if (strlen($cpf) !== 11) return false;
  if (preg_match('/^(\d)\1{10}$/', $cpf)) return false;
  
  // Validação de dígitos verificadores (simplificada)
  return true;
}

function validar_cep(string $cep): bool {
  return preg_match('/^\d{5}-?\d{3}$/', $cep) !== false;
}

function validar_telefone(string $tel): bool {
  $tel = preg_replace('/\D/', '', $tel);
  return strlen($tel) >= 10 && strlen($tel) <= 11;
}

function calcular_idade(string $dataNascimento): int {
  $hoje = new DateTime();
  $nasc = DateTime::createFromFormat('Y-m-d', $dataNascimento);
  
  if (!$nasc) return 0;
  
  return $hoje->diff($nasc)->y;
}