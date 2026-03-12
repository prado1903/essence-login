<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';

auth_require();

$user = auth_user();
$displayName = trim((string)($user['nome'] ?? ''));
if ($displayName === '') $displayName = (string)($user['email'] ?? 'Usuário');

$pageTitle = (string)($pageTitle ?? 'Sistema');
$activeKey = (string)($activeKey ?? '');
?>
<!doctype html>
<html lang="pt-br">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= h($pageTitle) ?></title>

  <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/style.css'), ENT_QUOTES, 'UTF-8') ?>">

  <?php if (!empty($extraCss) && is_array($extraCss)): ?>
    <?php foreach ($extraCss as $css): ?>
      <link rel="stylesheet" href="<?= htmlspecialchars(base_url($css), ENT_QUOTES, 'UTF-8') ?>">
    <?php endforeach; ?>
  <?php endif; ?>
  <style>
    .topbar{display:flex;align-items:center;justify-content:space-between;gap:12px}
    .topbar-left{display:flex;align-items:center;gap:12px}
    .topbar-center{flex:1;display:flex;justify-content:center}
    .topbar-right{display:flex;align-items:center;gap:12px}

    /* Controles da agenda no topbar */
    .agenda-top-controls{display:flex;gap:10px;align-items:center;flex-wrap:wrap;justify-content:center}
    .agenda-top-controls .btn{height:34px}
    .agenda-top-controls input[type="date"]{height:34px;padding:0 10px;border-radius:10px;border:1px solid #cbd5e1}
    .agenda-top-controls .segment{display:flex;border:1px solid #cbd5e1;border-radius:12px;overflow:hidden}
    .agenda-top-controls .segment button{border:0;background:#fff;padding:7px 10px;font-weight:800}
    .agenda-top-controls .segment button.active{background:#0f172a;color:#fff}

    @media (max-width: 900px){
      .topbar{flex-wrap:wrap}
      .topbar-center{order:3;flex-basis:100%;justify-content:flex-start}
    }
  </style>
</head>
<body class="app">

  <div class="overlay" id="overlay" hidden></div>

  <aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
      <div class="brand">
        <div class="brand-mark">E</div>
        <div class="brand-text">
          <div class="brand-title">Essence</div>
          <div class="brand-subtitle">Sistema</div>
        </div>
      </div>

      <button class="icon-btn" type="button" id="menuToggle" aria-label="Abrir/fechar menu" aria-controls="sidebar" aria-expanded="true">
        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
          <path d="M4 6h16M4 12h16M4 18h16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
        </svg>
      </button>
    </div>

    <nav class="menu" aria-label="Menu principal">
      <div class="menu-section">Agenda</div>

      <a data-nav class="menu-item <?= isActive('agenda_diaria', $activeKey) ?>" href="<?= h(base_url('agenda/index.php')) ?>?view=diaria">
        <span class="menu-icon" aria-hidden="true">
          <!-- Diária -->
          <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M8 3v2M16 3v2M4.5 8.5h15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
            <path d="M6 5h12a2 2 0 0 1 2 2v13a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z" fill="none" stroke="currentColor" stroke-width="2"/>
          </svg>
        </span>
        <span class="menu-label">Diária</span>
      </a>

      <a data-nav class="menu-item <?= isActive('agenda_semanal', $activeKey) ?>" href="<?= h(base_url('agenda.php')) ?>?view=semanal">
        <span class="menu-icon" aria-hidden="true">
          <!-- Semanal -->
          <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M8 3v2M16 3v2M4.5 8.5h15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
            <path d="M6 5h12a2 2 0 0 1 2 2v13a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z" fill="none" stroke="currentColor" stroke-width="2"/>
            <path d="M7 11h3M11 11h3M15 11h2M7 15h3M11 15h3M15 15h2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
          </svg>
        </span>
        <span class="menu-label">Semanal</span>
      </a>

      <a data-nav class="menu-item <?= isActive('agenda_mensal', $activeKey) ?>" href="<?= h(base_url('agenda.php')) ?>?view=mensal">
        <span class="menu-icon" aria-hidden="true">
          <!-- Mensal -->
          <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M8 3v2M16 3v2M4.5 8.5h15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
            <path d="M6 5h12a2 2 0 0 1 2 2v13a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z" fill="none" stroke="currentColor" stroke-width="2"/>
            <path d="M7 11h2M11 11h2M15 11h2M7 15h2M11 15h2M15 15h2M7 19h2M11 19h2M15 19h2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
          </svg>
        </span>
        <span class="menu-label">Mensal</span>
      </a>

      <div class="menu-divider"></div>

      <div class="menu-section">Cadastro</div>
      <a data-nav class="menu-item <?= isActive('clientes', $activeKey) ?>" href="<?= h(base_url('clientes/index.php')) ?>">
        <span class="menu-icon" aria-hidden="true">
          <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M16 21v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
            <path d="M9 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8z" fill="none" stroke="currentColor" stroke-width="2"/>
            <path d="M22 21v-1a3 3 0 0 0-2.2-2.9" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
            <path d="M16 3.3a4 4 0 0 1 0 7.4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
          </svg>
        </span>
        <span class="menu-label">Clientes</span>
      </a>
<a data-nav class="menu-item <?= isActive('cad_bloqueios', $activeKey) ?>" href="<?= h(base_url('agenda/bloqueios.php')) ?>">
  <span class="menu-icon" aria-hidden="true">
    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
      <path d="M8 3v2M16 3v2M4.5 8.5h15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
      <path d="M6 5h12a2 2 0 0 1 2 2v13a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z" fill="none" stroke="currentColor" stroke-width="2"/>
      <path d="M7 12h10M7 16h6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
    </svg>
  </span>
  <span class="menu-label">Férias / Feriados</span>
</a>
      <div class="menu-divider"></div>

      <div class="menu-section">Financeiro</div>

        <a data-nav class="menu-item <?= isActive('fin_dashboard', $activeKey) ?>" href="<?= h(base_url('financeiro/dashboard.php')) ?>">
          <span class="menu-icon" aria-hidden="true">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
              <path d="M3 3v18h18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
              <path d="M7 14l3-3 3 2 5-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </span>
          <span class="menu-label">Dashboard</span>
        </a>

        <a data-nav class="menu-item <?= isActive('fin_faturamento', $activeKey) ?>" href="<?= h(base_url('financeiro/faturamento.php')) ?>">
          <span class="menu-icon" aria-hidden="true">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
              <path d="M3 3v18h18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
              <path d="M7 14l3-3 3 2 5-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </span>
          <span class="menu-label">Faturamento</span>
        </a>

        <a data-nav class="menu-item <?= isActive('fin_plano', $activeKey) ?>" href="<?= h(base_url('financeiro/plano_contas.php')) ?>">
 
          <span class="menu-icon" aria-hidden="true">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
              <path d="M4 6h16M4 12h16M4 18h16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
            </svg>
          </span>
          <span class="menu-label">Plano de Contas</span>
        </a>

        <a data-nav class="menu-item <?= isActive('fin_contas', $activeKey) ?>" href="<?= h(base_url('financeiro/contas_financeiras.php')) ?>">
          <span class="menu-icon" aria-hidden="true">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
              <path d="M3 7h18v10H3z" fill="none" stroke="currentColor" stroke-width="2"/>
              <path d="M7 11h3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
            </svg>
          </span>
          <span class="menu-label">Contas (Caixa/Bancos)</span>
        </a>

        <a data-nav class="menu-item <?= isActive('fin_mov', $activeKey) ?>" href="<?= h(base_url('financeiro/movimentos.php')) ?>">
          <span class="menu-icon" aria-hidden="true">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
              <path d="M12 2v20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
              <path d="M7 7l5-5 5 5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
              <path d="M7 17l5 5 5-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </span>
          <span class="menu-label">Movimentos</span>
        </a>

        <a data-nav class="menu-item <?= isActive('fin_pagar', $activeKey) ?>" href="<?= h(base_url('financeiro/contas_pagar.php')) ?>">
          <span class="menu-icon" aria-hidden="true">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
              <path d="M12 5v14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
              <path d="M7 14l5 5 5-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </span>
          <span class="menu-label">Contas a Pagar</span>
        </a>

        <a data-nav class="menu-item <?= isActive('fin_receber', $activeKey) ?>" href="<?= h(base_url('financeiro/contas_receber.php')) ?>">
          <span class="menu-icon" aria-hidden="true">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
              <path d="M12 5v14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
              <path d="M7 14l5 5 5-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </span>
          <span class="menu-label">Contas a Receber</span>
        </a>

        <a data-nav class="menu-item <?= isActive('fin_fluxo', $activeKey) ?>" href="<?= h(base_url('financeiro/fluxo_caixa.php')) ?>">
          <span class="menu-icon" aria-hidden="true">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
              <path d="M12 5v14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
              <path d="M7 14l5 5 5-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </span>
          <span class="menu-label">Fluxo de Caixa</span>
        </a>

    </nav>
  </aside>

  <div class="main" id="main">
    <header class="topbar">
      <div class="topbar-left">
        <div class="page-title"><?= h($pageTitle) ?></div>
      </div>
      <?php if (!empty($topbarCenterHtml)): ?>
        <div class="topbar-center">
          <?= (string)$topbarCenterHtml ?>
        </div>
      <?php endif; ?>
      <div class="topbar-right">
        <div class="user-chip" title="<?= h((string)($user['email'] ?? '')) ?>">
          <span class="user-name"><?= h($displayName) ?></span>
        </div>

        <a class="logout" href="<?= h(base_url('logout.php')) ?>" title="Sair" aria-label="Sair">
          <span class="logout-text">Sair</span>
        </a>
      </div>
    </header>

    <main class="content">
      <?= (string)($contentHtml ?? '') ?>
    </main>
  </div>

  <script src="<?= h(base_url('assets/app.js')) ?>"></script>
</body>
</html>