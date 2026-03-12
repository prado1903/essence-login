<?php
declare(strict_types=1);

const UPLOAD_DIR = __DIR__ . '/../uploads/pacientes/';
const MAX_FILE_SIZE = 5 * 1024 * 1024; // 5MB
const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

function salvar_foto_paciente_por_id(array $file, int $idPaciente): ?string {
  if ($idPaciente <= 0) return null;

  if (!isset($file['tmp_name'], $file['error'], $file['size'], $file['name'])) return null;
  if ((int)$file['error'] !== UPLOAD_ERR_OK) return null;

  $maxSize = 5 * 1024 * 1024; // 5MB
  if ((int)$file['size'] <= 0 || (int)$file['size'] > $maxSize) return null;

  // MIME real (não confiar só na extensão)
  $finfo = new finfo(FILEINFO_MIME_TYPE);
  $mime = $finfo->file($file['tmp_name']);

  $ext = null;
  if ($mime === 'image/jpeg') $ext = 'jpg';
  elseif ($mime === 'image/png') $ext = 'png';
  elseif ($mime === 'image/webp') $ext = 'webp';
  else return null;

  // uploads na raiz do projeto
  $uploadDir = dirname(__DIR__) . '/uploads';
  if (!is_dir($uploadDir)) {
    if (!mkdir($uploadDir, 0775, true)) return null;
  }

  // nome final baseado no ID
  $filename = $idPaciente . '.' . $ext;
  $dest = $uploadDir . '/' . $filename;

  // move
  if (!move_uploaded_file($file['tmp_name'], $dest)) return null;

  return $filename; // salvar no banco (ex.: "123.jpg")
}