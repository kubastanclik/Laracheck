// Dashboard behaviour: chart tooltips, copy buttons, the Ctrl/Cmd+K command palette, theme preview.
document.addEventListener('DOMContentLoaded', () => {
  charts();
  copyButtons();
  palette();
  themePreview();
  updates();
});

// New laracheck version: warm the cached status in the background, and remember a dismissed banner.
function updates() {
  const ping = document.querySelector('[data-update-ping]');
  if (ping) fetch(ping.dataset.updatePing, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).catch(() => {});

  const banner = document.querySelector('[data-update-banner]');
  if (!banner) return;
  const key = 'laracheck:dismissed-update';
  if (localStorage.getItem(key) === banner.dataset.version) banner.remove();
  banner.querySelector('[data-dismiss-update]')?.addEventListener('click', () => {
    localStorage.setItem(key, banner.dataset.version);
    banner.remove();
  });
}

function charts() {
  document.querySelectorAll('.chart').forEach((chart) => {
    const tip = chart.querySelector('.chart-tip');
    chart.querySelectorAll('[data-tip]').forEach((hit) => {
      hit.addEventListener('mouseenter', () => {
        tip.innerHTML = hit.dataset.tip;
        tip.style.display = 'block';
      });
      hit.addEventListener('mousemove', (e) => {
        const box = chart.getBoundingClientRect();
        const half = tip.offsetWidth / 2;
        // keep the (centered) tooltip inside the chart so the card edge never clips it
        const x = Math.min(Math.max(e.clientX - box.left, half), box.width - half);
        tip.style.left = `${x}px`;
        tip.style.top = `${e.clientY - box.top}px`;
      });
      hit.addEventListener('mouseleave', () => { tip.style.display = 'none'; });
    });
  });
}

function copyButtons() {
  document.querySelectorAll('[data-copy]').forEach((btn) => {
    btn.addEventListener('click', () => {
      navigator.clipboard.writeText(document.querySelector(btn.dataset.copy).innerText.trim());
      const old = btn.textContent;
      btn.textContent = btn.dataset.copied || '✓';
      setTimeout(() => { btn.textContent = old; }, 1200);
    });
  });
}

function themePreview() {
  document.querySelectorAll('input[name=theme]').forEach((radio) => {
    radio.addEventListener('change', () => { document.documentElement.dataset.theme = radio.value; });
  });
}

function palette() {
  const dialog = document.getElementById('palette');
  if (!dialog) return;

  const input = dialog.querySelector('input');
  const list = dialog.querySelector('#palette-results');
  const isMac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);
  document.querySelectorAll('[data-shortcut]').forEach((el) => { el.textContent = isMac ? '⌘K' : 'Ctrl K'; });

  let items = [];
  let active = 0;
  let controller = null;
  let timer = null;

  const escape = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const mark = (text, q) => {
    const safe = escape(text);
    if (!q) return safe;
    const i = text.toLowerCase().indexOf(q.toLowerCase());
    if (i < 0) return safe;
    return escape(text.slice(0, i)) + '<mark>' + escape(text.slice(i, i + q.length)) + '</mark>' + escape(text.slice(i + q.length));
  };

  const open = () => {
    if (dialog.open) return;
    dialog.showModal();
    input.select();
    search(input.value);
  };

  const render = (results, q) => {
    items = results;
    active = 0;
    if (!results.length) {
      list.innerHTML = `<li class="palette-empty">${escape(dialog.dataset.empty)}</li>`;
      return;
    }
    let group = null;
    list.innerHTML = results.map((r, i) => {
      const head = r.group !== group ? `<li class="palette-group" role="presentation">${escape((group = r.group))}</li>` : '';
      const icon = r.icon
        ? `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${escape(r.icon)}"/></svg>`
        : '<span class="palette-dot" aria-hidden="true"></span>';
      return `${head}<li role="option" id="palette-${i}" data-index="${i}" aria-selected="${i === 0}">
        <a href="${escape(r.url)}" tabindex="-1">${icon}<span class="min-w-0 grow"><span class="palette-title">${mark(r.title, q)}</span>${r.subtitle ? `<span class="palette-sub">${mark(r.subtitle, q)}</span>` : ''}</span></a></li>`;
    }).join('');
    highlight();
  };

  const highlight = () => {
    list.querySelectorAll('[role=option]').forEach((el) => {
      const on = Number(el.dataset.index) === active;
      el.setAttribute('aria-selected', String(on));
      if (on) el.scrollIntoView({ block: 'nearest' });
    });
    input.setAttribute('aria-activedescendant', items.length ? `palette-${active}` : '');
  };

  const search = (q) => {
    clearTimeout(timer);
    timer = setTimeout(() => {
      if (controller) controller.abort();
      controller = new AbortController();
      fetch(`${dialog.dataset.endpoint}?q=${encodeURIComponent(q.trim())}`, {
        headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal,
      })
        .then((r) => r.json())
        .then((data) => render(data.results || [], q.trim()))
        .catch((e) => { if (e.name !== 'AbortError') list.innerHTML = `<li class="palette-empty">${escape(dialog.dataset.error)}</li>`; });
    }, q ? 120 : 0);
  };

  const go = (index, newTab) => {
    const item = items[index];
    if (!item) return;
    if (newTab) window.open(item.url, '_blank');
    else window.location.href = item.url;
  };

  document.addEventListener('keydown', (e) => {
    const typing = e.target.closest && e.target.closest('input, textarea, select, [contenteditable]');
    if ((e.key === 'k' || e.key === 'K') && (e.metaKey || e.ctrlKey)) {
      e.preventDefault();
      dialog.open ? dialog.close() : open();
    } else if (e.key === '/' && !typing && !dialog.open) {
      e.preventDefault();
      open();
    }
  });

  document.querySelectorAll('[data-palette-open]').forEach((btn) => btn.addEventListener('click', open));

  input.addEventListener('input', () => search(input.value));
  input.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowDown') { e.preventDefault(); active = Math.min(items.length - 1, active + 1); highlight(); }
    if (e.key === 'ArrowUp') { e.preventDefault(); active = Math.max(0, active - 1); highlight(); }
    if (e.key === 'Enter') { e.preventDefault(); go(active, e.metaKey || e.ctrlKey); }
  });

  list.addEventListener('mousemove', (e) => {
    const option = e.target.closest('[role=option]');
    if (option && Number(option.dataset.index) !== active) { active = Number(option.dataset.index); highlight(); }
  });

  // a click on the backdrop (outside the box) closes
  dialog.addEventListener('click', (e) => { if (e.target === dialog) dialog.close(); });
}
