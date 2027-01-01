export function initAdminNavigation() {
  const menu = document.querySelector('.admin-mobile-nav');
  if (!menu) return;
  const input = menu.querySelector('.admin-nav-search input');
  input.addEventListener('input', () => {
    const term = input.value.trim().toLocaleLowerCase('id');
    for (const section of menu.querySelectorAll('.admin-nav-section')) {
      for (const link of section.querySelectorAll('.admin-nav-link')) {
        link.hidden = !link.textContent.toLocaleLowerCase('id').includes(term);
      }
      section.hidden = ![...section.querySelectorAll('.admin-nav-link')].some(link => !link.hidden);
    }
  });
  menu.addEventListener('keydown', event => {
    if (event.key === 'Escape' && matchMedia('(max-width:760px)').matches) {
      menu.open = false;
      menu.querySelector('summary').focus();
    }
  });
}
