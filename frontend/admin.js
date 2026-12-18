(() => {
  const dataNode = document.getElementById('admin-chart-data');
  if (!dataNode) return;
  const data = JSON.parse(dataNode.textContent || '{}');
  let charts = [];

  const drawCharts = () => {
    if (typeof Chart === 'undefined') {
      document.querySelectorAll('.chart-fallback').forEach((element) => { element.hidden = false; });
      return;
    }
    charts.forEach((chart) => chart.destroy());
    const styles = getComputedStyle(document.body);
    const accent = styles.getPropertyValue('--accent').trim() || '#172554';
    const muted = styles.getPropertyValue('--text-secondary').trim() || '#64748B';
    const success = styles.getPropertyValue('--semantic-success').trim() || '#047857';
    const grid = styles.getPropertyValue('--border').trim() || '#E2E8F0';
    const text = styles.getPropertyValue('--text-secondary').trim() || '#64748B';
    const options = { responsive: true, maintainAspectRatio: false, plugins: { legend: { labels: { color: text, usePointStyle: true, boxWidth: 8 } } }, scales: { x: { ticks: { color: text, maxRotation: 0, autoSkip: true, maxTicksLimit: 7 }, grid: { color: grid } }, y: { beginAtZero: true, ticks: { color: text }, grid: { color: grid } } } };
    const activityCanvas = document.getElementById('activity-chart');
    const signupCanvas = document.getElementById('signup-chart');
    if (activityCanvas) charts.push(new Chart(activityCanvas, { type: 'line', data: { labels: (data.activity || []).map((item) => item.date), datasets: ['posts', 'comments', 'likes'].map((key, index) => ({ label: key, data: (data.activity || []).map((item) => item[key]), borderColor: [accent, muted, success][index], backgroundColor: 'transparent', borderWidth: 2, pointRadius: 2, tension: .25 })) }, options }));
    if (signupCanvas) charts.push(new Chart(signupCanvas, { type: 'line', data: { labels: (data.signups || []).map((item) => item.date), datasets: [{ label: 'Signups', data: (data.signups || []).map((item) => item.signups), borderColor: accent, backgroundColor: 'transparent', borderWidth: 2, pointRadius: 2, tension: .25 }] }, options }));
  };

  window.addEventListener('load', drawCharts);
  document.addEventListener('socialclub:themechange', drawCharts);
})();
