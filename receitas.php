<?php
declare(strict_types=1);

$pageTitle = 'Receitas';
$activeKey = 'receitas';

ob_start();
?>
<section class="card">
  <h2 class="title" style="margin-bottom:8px; font-size:18px;">Receitas</h2>
  <p class="subtitle" style="margin:0;">Tela em construção. Aqui ficará o controle de receitas.</p>
</section>
<?php
$contentHtml = ob_get_clean();

require __DIR__ . '/partials/layout.php';