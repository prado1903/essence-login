<?php
declare(strict_types=1);

const BASE_URL = '/Essence/essence-login';

require_once __DIR__ . '/helpers.php';

// Sessão com cookie correto para subpastas
if (session_status() !== PHP_SESSION_ACTIVE) {
  //$params = session_get_cookie_params();
  ini_set('session.gc_maxlifetime', '28800'); // 8 horas
  session_set_cookie_params([
      'lifetime' => 28800,
      'path' => '/Essence/essence-login/', // Caminho exato do seu projeto
      'domain' => $_SERVER['HTTP_HOST'],
      'secure' => false,
      'httponly' => true,
      'samesite' => 'Lax',
  ]);
  session_start();
}

// PDO (preencha as credenciais)
const DB_HOST = 'localhost';
const DB_PORT = '3306';
const DB_NAME = 'essencetech';
const DB_USER = 'root';
const DB_PASS = '';

if (!function_exists('pdo')) {
  function pdo(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;

    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
  }
}