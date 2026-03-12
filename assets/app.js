document.addEventListener('DOMContentLoaded', () => {
  // ===== 1) Validação: SOMENTE login =====
  const loginForm = document.getElementById('loginForm');
  if (loginForm) {
    loginForm.addEventListener('submit', (e) => {
      const email = loginForm.querySelector('#email')?.value?.trim() || '';
      const senha = loginForm.querySelector('#senha')?.value || '';
      if (!email || !senha) {
        e.preventDefault();
        alert('Preencha e-mail e senha.');
      }
    });
  }

  // ===== 2) Sidebar =====
  const btn = document.getElementById('menuToggle');
  const overlay = document.getElementById('overlay');
  const sidebar = document.getElementById('sidebar');

  if (!btn || !sidebar) return;

  const KEY = 'sidebarState'; // 'expanded' | 'collapsed'
  const isMobile = () => window.matchMedia('(max-width: 900px)').matches;

  const syncOverlay = () => {
    if (!overlay) return;
    const open = document.body.classList.contains('sidebar-open');
    overlay.hidden = !(open && isMobile());
  };

  const closeMobileOverlay = () => {
    document.body.classList.remove('sidebar-open');
    btn.setAttribute('aria-expanded', 'false');
    syncOverlay();
  };

  const openMobileOverlay = () => {
    document.body.classList.add('sidebar-open');
    btn.setAttribute('aria-expanded', 'true');
    syncOverlay();
  };

  const setDesktopState = (state) => {
    if (state === 'collapsed') {
      document.body.classList.add('sidebar-collapsed');
      localStorage.setItem(KEY, 'collapsed');
      btn.setAttribute('aria-expanded', 'false');
    } else {
      document.body.classList.remove('sidebar-collapsed');
      localStorage.setItem(KEY, 'expanded');
      btn.setAttribute('aria-expanded', 'true');
    }
  };

  const restore = () => {
    if (isMobile()) {
      // No mobile: sempre recolhido por CSS; overlay fechado por padrão
      document.body.classList.remove('sidebar-open');
      document.body.classList.remove('sidebar-collapsed');
      btn.setAttribute('aria-expanded', 'false');
      syncOverlay();
      return;
    }

    const saved = localStorage.getItem(KEY) || 'expanded';
    setDesktopState(saved);
  };

  const toggle = () => {
    if (isMobile()) {
      const open = document.body.classList.contains('sidebar-open');
      open ? closeMobileOverlay() : openMobileOverlay();
      return;
    }

    const collapsed = document.body.classList.contains('sidebar-collapsed');
    setDesktopState(collapsed ? 'expanded' : 'collapsed');
  };

  btn.addEventListener('click', toggle);

  if (overlay) overlay.addEventListener('click', closeMobileOverlay);

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeMobileOverlay();
  });

  // Ao clicar em qualquer item do menu no mobile, fecha o overlay e volta ao recolhido
  sidebar.addEventListener('click', (e) => {
    const link = e.target.closest('[data-nav]');
    if (!link) return;
    if (isMobile()) closeMobileOverlay();
  });

  window.addEventListener('resize', restore);

  restore();
});

// ===== 3) Tabs (para visualizar.php) =====
const tabButtons = document.querySelectorAll('.tab-btn');
const tabPanels = document.querySelectorAll('.tab-panel');

if (tabButtons.length && tabPanels.length) {
  tabButtons.forEach(btn => {
    btn.addEventListener('click', () => {
      // Remove active de todos
      tabButtons.forEach(b => b.classList.remove('active'));
      tabPanels.forEach(p => p.classList.remove('active'));

      // Adiciona active no clicado
      btn.classList.add('active');
      const target = document.getElementById(btn.dataset.tab);
      if (target) target.classList.add('active');
    });
  });
}