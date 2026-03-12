<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
auth_require();
?>
<!doctype html>
<html lang="pt-br">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Dashboard</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
  <main class="page">
    <section class="card">
      <h1 class="title">Dashboard</h1>
      <p class="subtitle">Você está logado.</p>
      <a class="btn btn-secondary" href="logout.php">Sair</a>
    </section>
  </main>
</body>
</html>