// Session replay player on the dashboard's session page: rrweb Replayer + our own controls,
// with the session timeline (page views, requests, errors) as markers and jump targets.
import { Replayer } from '@rrweb/replay';

const root = document.getElementById('replay');

if (root) {
  const stage = root.querySelector('[data-stage]');
  const message = (text) => { stage.innerHTML = ''; const p = document.createElement('div'); p.className = 'replay-message'; p.textContent = text; stage.append(p); };

  fetch(root.dataset.src, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
    .then((r) => (r.ok ? r.json() : Promise.reject(r.status)))
    .then((events) => (events.length > 1 ? mount(events) : message(root.dataset.labelError)))
    .catch(() => message(root.dataset.labelError));
}

function clock(ms) {
  const s = Math.max(0, Math.round(ms / 1000));
  return s >= 3600
    ? `${Math.floor(s / 3600)}:${String(Math.floor((s % 3600) / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`
    : `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}

function mount(events) {
  events.sort((a, b) => a.timestamp - b.timestamp);
  const stage = root.querySelector('[data-stage]');
  stage.innerHTML = '';

  const replayer = new Replayer(events, {
    root: stage, skipInactive: true, showWarning: false, showDebug: false, mouseTail: false, triggerFocus: false, UNSAFE_replayCanvas: false,
  });
  const { startTime, totalTime } = replayer.getMetaData();

  const toggle = root.querySelector('[data-toggle]');
  const clockEl = root.querySelector('[data-clock]');
  const track = root.querySelector('[data-track]');
  const progress = root.querySelector('[data-progress]');
  const items = [...document.querySelectorAll('[data-timeline] [data-at]')];
  let playing = false;

  // keep the recorded viewport inside the card, scaled down when needed
  const fit = () => {
    const wrapper = stage.querySelector('.replayer-wrapper');
    const iframe = wrapper && wrapper.querySelector('iframe');
    if (!iframe) return;
    const w = Number(iframe.width) || iframe.offsetWidth;
    const h = Number(iframe.height) || iframe.offsetHeight;
    const maxH = Math.max(320, window.innerHeight * 0.68);
    const scale = Math.min(stage.clientWidth / w, maxH / h, 1);
    wrapper.style.transform = `scale(${scale})`;
    wrapper.style.transformOrigin = 'top left';
    wrapper.style.left = `${Math.max(0, (stage.clientWidth - w * scale) / 2)}px`;
    stage.style.height = `${Math.round(h * scale)}px`;
  };
  replayer.on('resize', () => requestAnimationFrame(fit));
  window.addEventListener('resize', fit);

  // markers on the track
  for (const item of items) {
    const offset = Number(item.dataset.at) - startTime;
    if (offset < 0 || offset > totalTime) continue;
    const marker = document.createElement('button');
    marker.type = 'button';
    marker.className = `replay-marker replay-marker-${item.dataset.kind}`;
    marker.style.left = `${(offset / totalTime) * 100}%`;
    marker.title = item.querySelector('a, .truncate')?.textContent.trim() || '';
    marker.addEventListener('click', (e) => { e.stopPropagation(); seek(offset); });
    track.append(marker);
  }

  const setPlaying = (value) => {
    playing = value;
    toggle.textContent = value ? root.dataset.labelPause : root.dataset.labelPlay;
  };

  const seek = (offset, play = playing) => {
    const at = Math.min(Math.max(0, offset), totalTime);
    if (play) replayer.play(at); else replayer.pause(at);
    setPlaying(play);
    render();
  };

  const render = () => {
    const t = Math.min(replayer.getCurrentTime(), totalTime);
    progress.style.width = `${(t / totalTime) * 100}%`;
    track.setAttribute('aria-valuenow', String(Math.round((t / totalTime) * 100)));
    clockEl.textContent = `${clock(t)} / ${clock(totalTime)}`;
    const now = startTime + t;
    let current = null;
    for (const item of items) {
      const past = Number(item.dataset.at) <= now;
      item.classList.toggle('is-past', past);
      if (past) current = item;
    }
    items.forEach((item) => item.classList.toggle('is-current', item === current));
  };

  const loop = () => { render(); requestAnimationFrame(loop); };
  requestAnimationFrame(loop);

  replayer.on('finish', () => setPlaying(false));

  toggle.disabled = false;
  toggle.addEventListener('click', () => {
    if (playing) {
      replayer.pause();
      setPlaying(false);
    } else {
      const t = replayer.getCurrentTime();
      seek(t >= totalTime - 50 ? 0 : t, true);
    }
  });

  track.addEventListener('click', (e) => {
    const box = track.getBoundingClientRect();
    seek(((e.clientX - box.left) / box.width) * totalTime);
  });
  track.addEventListener('keydown', (e) => {
    const step = e.shiftKey ? 30000 : 5000;
    if (e.key === 'ArrowRight') { e.preventDefault(); seek(replayer.getCurrentTime() + step); }
    if (e.key === 'ArrowLeft') { e.preventDefault(); seek(replayer.getCurrentTime() - step); }
  });

  root.querySelector('[data-speed]').addEventListener('change', (e) => replayer.setConfig({ speed: Number(e.target.value) }));
  root.querySelector('[data-skip]').addEventListener('change', (e) => replayer.setConfig({ skipInactive: e.target.checked }));

  document.querySelectorAll('[data-seek]').forEach((button) => {
    button.addEventListener('click', () => {
      seek(Number(button.dataset.seek) - startTime, true);
      root.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === ' ' && !e.target.closest('input, select, textarea, button, [contenteditable]')) {
      e.preventDefault();
      toggle.click();
    }
  });

  // ?t= (from an issue or trace): stop a moment before it
  const start = Number(root.dataset.start);
  seek(start ? start - startTime - 2000 : 0, false);
  requestAnimationFrame(fit);
}
