import * as bootstrap from 'bootstrap';
window.bootstrap = bootstrap;

// zxcvbn (≈800 kB of dictionaries) is loaded on demand by initPasswordMeters()
// only on pages that actually have a password meter.

// ---------------------------------------------------------------------------
// Theme (persisted in localStorage; <html data-bs-theme> drives everything)
// ---------------------------------------------------------------------------
const html = document.documentElement;

function applyTheme(theme) {
  html.setAttribute('data-bs-theme', theme);
  try { localStorage.setItem('theme', theme); } catch (e) { /* private mode */ }
  document.querySelectorAll('[data-theme-icon]').forEach((el) => {
    el.className = 'bi ' + (theme === 'dark' ? 'bi-sun' : 'bi-moon-stars');
  });
  document.querySelectorAll('[data-theme-toggle]').forEach((el) => {
    el.setAttribute('aria-label', theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode');
    el.setAttribute('title', theme === 'dark' ? 'Light mode' : 'Dark mode');
  });
  const label = document.getElementById('themeLabel');
  if (label) label.textContent = theme === 'dark' ? 'Light' : 'Dark';
}

window.toggleTheme = function () {
  applyTheme(html.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark');
};

let saved = 'dark';
try { saved = localStorage.getItem('theme') || 'dark'; } catch (e) { /* ignore */ }
applyTheme(saved);

// ---------------------------------------------------------------------------
// Design (Classic / Liquid Glass): <html data-design="glass">, independent of mode.
// The pre-paint script in the layouts sets it; the Profile picker changes it live.
// ---------------------------------------------------------------------------
function applyDesign(design) {
  if (design === 'glass') html.setAttribute('data-design', 'glass');
  else html.removeAttribute('data-design');
  try { localStorage.setItem('design', design === 'glass' ? 'glass' : 'classic'); } catch (e) { /* ignore */ }
}
window.applyDesign = applyDesign;

function initDesignPicker(form) {
  const status = form.querySelector('[data-design-status]');
  const save = form.querySelector('[data-design-save]');
  if (save) save.hidden = true; // with JS the choice saves itself
  // Never saved on the server: tick what this device shows (its localStorage choice)
  const shown = html.getAttribute('data-design') === 'glass' ? 'glass' : 'classic';
  const current = form.querySelector(`input[name="design"][value="${shown}"]`);
  if (current) current.checked = true;
  form.querySelectorAll('input[name="design"]').forEach((input) => {
    input.addEventListener('change', async () => {
      applyDesign(input.value);
      if (status) status.textContent = 'Saving…';
      try {
        const res = await fetch(form.action, {
          method: 'POST',
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          body: new FormData(form),
          credentials: 'same-origin',
        });
        if (!res.ok) throw new Error(String(res.status));
        if (status) status.textContent = 'Saved.';
      } catch (e) {
        if (status) status.textContent = 'Could not save: applied on this device only.';
        if (save) save.hidden = false;
      }
    });
  });
}

// ---------------------------------------------------------------------------
// Sidebar: off-canvas on small screens, collapsible rail on desktop
// ---------------------------------------------------------------------------
const body = document.body;

function setMini(on) {
  body.classList.toggle('sidebar-mini', on);
  try { localStorage.setItem('sidebar-mini', on ? '1' : '0'); } catch (e) { /* ignore */ }
}

try { if (localStorage.getItem('sidebar-mini') === '1') body.classList.add('sidebar-mini'); } catch (e) { /* ignore */ }

document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('[data-theme-toggle]').forEach((el) => el.addEventListener('click', window.toggleTheme));
  document.querySelectorAll('[data-theme-icon]').forEach(() => applyTheme(html.getAttribute('data-bs-theme')));
  document.querySelectorAll('form[data-design-picker]').forEach(initDesignPicker);

  // <select data-autosubmit>: submit its form on change (no inline handlers)
  document.querySelectorAll('[data-autosubmit]').forEach((el) =>
    el.addEventListener('change', () => el.form && el.form.submit()));

  // <button class="copy-cell" data-copy="…">: copy the value, confirm briefly
  document.querySelectorAll('.copy-cell').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const value = btn.dataset.copy || '';
      if (!value) return;
      try {
        await navigator.clipboard.writeText(value);
        btn.classList.add('copied');
        btn.setAttribute('aria-label', 'Copied ' + value);
        setTimeout(() => { btn.classList.remove('copied'); btn.removeAttribute('aria-label'); }, 1200);
      } catch (e) { /* clipboard blocked: the value is still visible to select */ }
    });
  });

  document.querySelectorAll('[data-sidebar-toggle]').forEach((el) =>
    el.addEventListener('click', () => body.classList.toggle('sidebar-open')));
  document.querySelectorAll('[data-sidebar-close]').forEach((el) =>
    el.addEventListener('click', () => body.classList.remove('sidebar-open')));
  document.querySelectorAll('[data-sidebar-mini]').forEach((el) =>
    el.addEventListener('click', () => setMini(!body.classList.contains('sidebar-mini'))));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') body.classList.remove('sidebar-open'); });

  // Expanding a group while the rail is collapsed should widen it again
  document.querySelectorAll('.sidebar [data-bs-toggle="collapse"]').forEach((el) =>
    el.addEventListener('click', () => { if (body.classList.contains('sidebar-mini')) setMini(false); }));

  // Disable submit buttons on submit to prevent double-submission and give
  // visual feedback. Opt out with data-no-loading on the form.
  document.querySelectorAll('form').forEach((form) => {
    form.addEventListener('submit', () => {
      if (form.hasAttribute('data-no-loading') || !form.checkValidity()) return;
      form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((btn) => {
        btn.disabled = true;
        btn.classList.add('disabled');
        if (btn.tagName === 'BUTTON' && !btn.dataset.originalHtml) {
          btn.dataset.originalHtml = btn.innerHTML;
          btn.innerHTML =
            '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>' +
            (btn.dataset.loadingText || 'Working…');
        }
      });
    });
  });
});

// ---------------------------------------------------------------------------
// Password strength meters (inputs with data-password-meter="<id>")
// ---------------------------------------------------------------------------
function strengthToLabel(score) { return ['Very weak', 'Weak', 'Fair', 'Good', 'Strong'][score] || 'Very weak'; }
function strengthToWidth(score) { return [10, 25, 50, 75, 100][score] || 10; }

window.initPasswordMeters = async function () {
  const inputs = document.querySelectorAll('input[data-password-meter]');
  if (!inputs.length) return;
  const { default: zxcvbn } = await import('zxcvbn');
  window.zxcvbn = zxcvbn;

  inputs.forEach((input) => {
    const id = input.getAttribute('data-password-meter');
    const textEl = document.getElementById(id + '-text');
    const barEl = document.getElementById(id + '-bar');
    if (!textEl || !barEl) return;

    const update = () => {
      const val = input.value || '';
      if (!val.length) { textEl.textContent = ''; barEl.style.width = '0%'; barEl.className = 'progress-bar'; return; }
      const r = zxcvbn(val);
      textEl.textContent = strengthToLabel(r.score);
      barEl.style.width = strengthToWidth(r.score) + '%';
      barEl.className = 'progress-bar ' + (r.score <= 1 ? 'bg-danger' : r.score === 2 ? 'bg-warning' : r.score === 3 ? 'bg-info' : 'bg-success');
    };
    input.addEventListener('input', update);
    update();
  });
};
document.addEventListener('DOMContentLoaded', () => window.initPasswordMeters());
