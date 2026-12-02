(() => {
  const menus = Array.from(document.querySelectorAll('header .disclosure'));
  function closeOthers(keep) {
    menus.forEach(menu => { if (menu !== keep) menu.open = false; });
  }
  menus.forEach(menu => menu.addEventListener('toggle', () => {
    if (menu.open) closeOthers(menu);
  }));
  document.addEventListener('click', event => {
    if (!event.target.closest('header .disclosure') || event.target.closest('.mega a')) closeOthers(null);
  });
  document.addEventListener('focusin', event => {
    if (!event.target.closest('header .disclosure')) closeOthers(null);
  });
  document.addEventListener('keydown', event => {
    const active = menus.find(menu => menu.open);
    if (event.key === 'Escape' && active) {
      active.open = false;
      active.querySelector('summary').focus();
    }
  });
})();
