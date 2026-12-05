(() => {
  const menus = Array.from(document.querySelectorAll('header .disclosure'));
  function closeOthers(keep) {
    menus.forEach(menu => { if (menu !== keep) menu.open = false; });
  }
  menus.forEach(menu => menu.addEventListener('toggle', () => {
    if (menu.open) closeOthers(menu);
  }));
  // دسکتاپ: منو با هاور باز می‌شود و نیازی به کلیک نیست
  const hoverable = matchMedia('(hover: hover) and (pointer: fine)');
  let leaveTimer = 0;
  menus.forEach(menu => {
    menu.addEventListener('pointerenter', ev => {
      if (!hoverable.matches || ev.pointerType === 'touch') return;
      clearTimeout(leaveTimer); closeOthers(menu); menu.open = true;
    });
    menu.addEventListener('pointerleave', ev => {
      if (!hoverable.matches || ev.pointerType === 'touch') return;
      leaveTimer = setTimeout(() => { menu.open = false; }, 160);
    });
    menu.querySelector('summary')?.addEventListener('click', ev => { if (hoverable.matches && menu.open && ev.detail > 0) ev.preventDefault(); });
  });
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
