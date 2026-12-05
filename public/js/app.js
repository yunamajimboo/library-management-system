// Small progressive enhancements: mobile nav, confirmations, prompts for reasons.
document.addEventListener('click', (e) => {
  const t = e.target.closest('[data-toggle-nav]');
  if (t) { document.body.classList.toggle('nav-open'); return; }
  if (document.body.classList.contains('nav-open') && !e.target.closest('.sidebar')) document.body.classList.remove('nav-open');
});
document.addEventListener('submit', (e) => {
  const f = e.target;
  if (f.dataset.confirm && !window.confirm(f.dataset.confirm)) { e.preventDefault(); return; }
  if (f.dataset.reason !== undefined) {
    const input = f.querySelector('input[name=reason]');
    if (input && !input.value) {
      const r = window.prompt(f.dataset.reason || 'Reason');
      if (!r) { e.preventDefault(); return; }
      input.value = r;
    }
  }
  const btn = f.querySelector('button[type=submit]:not([data-keep])');
  if (btn && !f.dataset.noLock) setTimeout(() => { btn.disabled = true; }, 0);
});
window.lms = {
  csrf: () => document.querySelector('meta[name=csrf-token]').content,
  money: (v) => (window.LMS_CURRENCY || '') + Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
  esc: (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])),
  async get(url) {
    const r = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
    const data = await r.json().catch(() => ({}));
    if (!r.ok) throw Object.assign(new Error(data.message || 'Request failed'), { data });
    return data;
  },
};
