// Hover tooltips for the server-rendered SVG charts.
document.addEventListener('DOMContentLoaded', () => {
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

  document.querySelectorAll('[data-copy]').forEach((btn) => {
    btn.addEventListener('click', () => {
      navigator.clipboard.writeText(document.querySelector(btn.dataset.copy).innerText.trim());
      const old = btn.textContent;
      btn.textContent = 'Skopiowano';
      setTimeout(() => { btn.textContent = old; }, 1200);
    });
  });
});
