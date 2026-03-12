<?php
declare(strict_types=1);


header('Location: clientes/index.php');
exit;

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

$pageTitle = 'Clientes';
$activeKey = 'clientes';

ob_start();
?>
<section class="card">
  <h2 class="title" style="margin-bottom:8px; font-size:18px;">Clientes</h2>
  <p class="subtitle" style="margin:0;">Tela em construção. Aqui ficará o cadastro/listagem de clientes.</p>
</section>
<?php
$contentHtml = ob_get_clean();

require __DIR__ . '/partials/layout.php';