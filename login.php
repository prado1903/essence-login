<?php
declare(strict_types=1);

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/auth.php';

if (auth_is_logged_in()) {
  redirect('agenda/index.php');
}

$erro = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $email = trim((string)($_POST['email'] ?? ''));
  $senha = (string)($_POST['senha'] ?? '');

  if (!csrf_validate($_POST['csrf_token'] ?? null)) {
    $erro = 'Falha de segurança. Recarregue a página e tente novamente.';
  } elseif ($email === '' || $senha === '') {
    $erro = 'Preencha e-mail e senha.';
  } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $erro = 'Informe um e-mail válido.';
  } else {
    $result = auth_login($email, $senha);
    if ($result === true) {
      redirect('agenda/index.php');
    }
    $erro = (string)$result;
  }
}
?>
<!doctype html>
<html lang="pt-br">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Login</title>
  <link rel="stylesheet" href="<?= h(base_url('assets/style.css')) ?>">
</head>
<body>
  <main class="page">
    <section class="card card-auth">
      <h1 class="title">Entrar</h1>
      <p class="subtitle">Acesse com seu e-mail e senha.</p>

      <?php if ($erro !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= h($erro) ?></div>
      <?php endif; ?>

      <form id="loginForm" method="post" class="form" novalidate>
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">

        <label class="label" for="email">E-mail</label>
        <input class="input" id="email" name="email" type="email" autocomplete="email" required value="<?= h($email) ?>">

        <label class="label" for="senha">Senha</label>
        <input class="input" id="senha" name="senha" type="password" autocomplete="current-password" required>

        <button class="btn btn-primary" type="submit">Entrar</button>
      </form>

      <p class="help">Problemas para entrar? Fale com o administrador.</p>
    </section>
  </main>

  <script src="<?= h(base_url('assets/app.js')) ?>"></script>
</body>
</html>