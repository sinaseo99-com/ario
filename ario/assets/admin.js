(() => {
  const add = document.getElementById('add-attr');
  if (add) add.addEventListener('click', () => {
    const body = document.getElementById('attr-rows'); const last = body.lastElementChild; const n = body.children.length;
    const row = last.cloneNode(true);
    row.querySelectorAll('input').forEach(i => { i.name = i.name.replace(/\[\d+\]/, '[' + n + ']'); if (i.type === 'checkbox') i.checked = i.name.includes('visible'); else i.value = ''; });
    body.appendChild(row); row.querySelector('input').focus();
  });
  const go = document.getElementById('run-go');
  if (go) go.addEventListener('click', async () => {
    go.disabled = true; const bar = document.getElementById('run-bar'), text = document.getElementById('run-text');
    for (;;) {
      const fd = new FormData(); fd.append('run', go.dataset.run); fd.append('_csrf', go.dataset.csrf);
      let d; try { const r = await fetch('/admin/import/run', { method: 'POST', body: fd, credentials: 'same-origin' }); d = await r.json(); } catch (e) { text.textContent = 'اتصال قطع شد؛ دوباره «ادامه» بزنید.'; go.disabled = false; return; }
      if (!d.ok) { text.textContent = d.message; go.disabled = false; return; }
      bar.max = d.total; bar.value = d.cursor; text.textContent = d.cursor + ' / ' + d.total;
      if (d.done) { location.reload(); return; }
    }
  });
})();
