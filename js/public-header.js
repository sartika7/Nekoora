const siteNavToggle = document.querySelector('.site-nav-toggle');
const siteNavMenu = document.getElementById('site-nav-menu');

if (siteNavToggle && siteNavMenu) {
  const closeSiteNavMenu = () => {
    if (!siteNavMenu.classList.contains('is-open')) {
      return;
    }

    siteNavMenu.classList.remove('is-open');
    siteNavToggle.setAttribute('aria-expanded', 'false');
    siteNavToggle.setAttribute('aria-label', 'Buka menu navigasi');
  };

  siteNavToggle.addEventListener('click', () => {
    const isOpen = siteNavMenu.classList.toggle('is-open');
    siteNavToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    siteNavToggle.setAttribute('aria-label', isOpen ? 'Tutup menu navigasi' : 'Buka menu navigasi');
  });

  siteNavMenu.querySelectorAll('a').forEach((link) => {
    link.addEventListener('click', closeSiteNavMenu);
  });

  document.addEventListener('click', (event) => {
    if (!siteNavMenu.contains(event.target) && !siteNavToggle.contains(event.target)) {
      closeSiteNavMenu();
    }
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      closeSiteNavMenu();
    }
  });

  window.addEventListener('scroll', closeSiteNavMenu, { passive: true });
}
