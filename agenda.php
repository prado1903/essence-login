<?php
declare(strict_types=1);

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

// Visão da agenda via querystring: diaria|semanal|mensal
$view = (string)($_GET['view'] ?? 'diaria');

$allowed = ['diaria', 'semanal', 'mensal'];
if (!in_array($view, $allowed, true)) {
  $view = 'diaria';
}

// Título da página e item ativo do menu
$pageTitleMap = [
  'diaria'  => 'Agenda Diária',
  'semanal' => 'Agenda Semanal',
  'mensal'  => 'Agenda Mensal',
];

$activeKeyMap = [
  'diaria'  => 'agenda_diaria',
  'semanal' => 'agenda_semanal',
  'mensal'  => 'agenda_mensal',
];

$pageTitle = $pageTitleMap[$view];
$activeKey = $activeKeyMap[$view];

// Conteúdo principal (placeholder por enquanto)
ob_start();
?>
<section class="card">
  <h2 class="title" style="margin-bottom:8px; font-size:18px;">
    <?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?>
  </h2>

  <p class="subtitle" style="margin:0;">
    Aqui entraremos com os detalhes da agenda depois (eventos, filtros, horários, etc.).
  </p>
</section>
<?php
$contentHtml = ob_get_clean();

// Renderiza o layout (menu + topbar + proteção por login)
$layoutPath = __DIR__ . '/partials/layout.php';
if (!file_exists($layoutPath)) {
  header('Content-Type: text/plain; charset=utf-8');
  echo "ERRO: layout.php não encontrado em: " . $layoutPath;
  exit;
}

require $layoutPath;


