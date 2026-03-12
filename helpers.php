<?php
declare(strict_types=1);

if (!function_exists('h')) {
  function h($s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
  }
}

if (!function_exists('isActive')) {
  function isActive(string $key, string $activeKey): string {
    return $key === $activeKey ? 'active' : '';
  }
}

if (!function_exists('base_url')) {
  function base_url(string $path = ''): string {
    $base = defined('BASE_URL') ? (string)BASE_URL : '';
    $base = rtrim($base, '/');
    $path = ltrim($path, '/');
    return $path === '' ? $base : ($base . '/' . $path);
  }
}

/* function redirect(string $path): void {
  header('Location: ' . base_url($path));
  exit;
} */

if (!function_exists('redirect')) {
  function redirect(string $path): void {
    $url = (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/'))
      ? $path
      : base_url($path);
    header('Location: ' . $url);
    exit;
  }
}

if (!function_exists('sanitizar_html_atendimento')) {
  function sanitizar_html_atendimento(string $html): string {
    $html = (string)$html;

    // Remove blocos perigosos
    $html = str_ireplace(['<script', '</script>'], ['<script', '</script>'], $html);
    $html = str_ireplace(['<iframe', '</iframe>'], ['<iframe', '</iframe>'], $html);
    $html = str_ireplace(['<style', '</style>'], ['<style', '</style>'], $html);

    // Permite apenas tags
    $allowed = '<b><i><ul><li><br><p><strong><em>';
    $html = strip_tags($html, $allowed);

    // Remove atributos
    $html = preg_replace('/<([a-z0-9]+)\s[^>]*>/i', '<$1>', $html);

    // Normaliza strong/em para b/i
    $html = str_ireplace(['<strong>', '</strong>'], ['<b>', '</b>'], $html);
    $html = str_ireplace(['<em>', '</em>'], ['<i>', '</i>'], $html);

    return trim($html);
  }
}

function monthName(int $m): string {
    $meses = [
        1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril',
        5 => 'Maio', 6 => 'Junho', 7 => 'Julho', 8 => 'Agosto',
        9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro'
    ];
    return $meses[$m] ?? '';
}

function csrf_verify(string $token): bool {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $sessionToken = (string)($_SESSION['csrf_token'] ?? '');
    return $token !== '' && $sessionToken !== '' && hash_equals($sessionToken, $token);
}