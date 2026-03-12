<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

if (!function_exists('csrf_token')) {
  function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
      $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf_token'];
  }
}

if (!function_exists('csrf_validate')) {
  function csrf_validate($token): bool {
    if (!is_string($token) || $token === '') return false;
    if (empty($_SESSION['csrf_token'])) return false;
    return hash_equals((string)$_SESSION['csrf_token'], $token);
  }
}