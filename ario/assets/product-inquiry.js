(() => {
  const button = document.querySelector('#inquire');
  const mobile = document.querySelector('.quote-mobile');
  mobile.onclick = () => button.click();
  if ('IntersectionObserver' in window) {
    new IntersectionObserver(([entry]) => { mobile.hidden = entry.isIntersecting; }).observe(button);
  }
  const form = document.querySelector('#lead form');
  form.onsubmit = event => {
    event.preventDefault();
    const data = new FormData(form);
    const summary = [data.get('brand'),data.get('version'),data.get('table'),data.get('configuration').trim()].filter(Boolean);
    form.querySelector('output').textContent = 'پیش‌نمایش استعلام شما · ' + summary.join(' · ');
  };
})();
