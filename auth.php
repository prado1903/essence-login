<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

if (!function_exists('auth_is_logged_in')) {
  function auth_is_logged_in(): bool {
    return !empty($_SESSION['user_id']);
  }
}

if (!function_exists('auth_user')) {
  function auth_user(): array {
    if (!auth_is_logged_in()) return [];
    return [
      'id' => (int)$_SESSION['user_id'],
      'nome' => (string)($_SESSION['user_name'] ?? ''),
      'email' => (string)($_SESSION['user_email'] ?? ''),
    ];
  }
}

if (!function_exists('auth_require')) {
  function auth_require(): void {
    if (!auth_is_logged_in()) {
      redirect('login.php');
    }
  }
}

/**
 * Ajuste aqui para a tabela real de usuários.
 * Exemplo esperado:
 * - tabela: usuarios
 * - colunas: id, nome, email, senha_hash
 */
if (!function_exists('auth_login')) {
  function auth_login(string $email, string $senha) {
    $stmt = pdo()->prepare("SELECT id, nome, email, senha_hash FROM usuarios WHERE email = :email LIMIT 1");
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if (!$user) return 'Usuário ou senha inválidos.';
    if (empty($user['senha_hash'])) return 'Usuário sem senha cadastrada.';

    if (!password_verify($senha, (string)$user['senha_hash'])) {
      return 'Usuário ou senha inválidos.';
    }

    // Sessão (ESSENCIAL)
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user_name'] = (string)$user['nome'];
    $_SESSION['user_email'] = (string)$user['email'];

    // Regenera id da sessão (boa prática)
    session_regenerate_id(true);

    return true;
  }
}

if (!function_exists('auth_logout')) {
  function auth_logout(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
      $p = session_get_cookie_params();
      setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], false, true);
    }
    session_destroy();
  }
}