(() => {
  const requestDataNode = document.getElementById('observability-request-data');
  const chartDataNode = document.getElementById('observability-chart-data');
  const chart = document.getElementById('observability-chart-svg');
  const empty = document.getElementById('observability-chart-empty');
  const modal = document.getElementById('observability-request-modal');
  const chartContainer = chart.closest('.observability-chart');
  if (!requestDataNode || !chartDataNode || !chart || !modal) return;

  const requests = JSON.parse(requestDataNode.textContent || '[]');
  const chartData = JSON.parse(chartDataNode.textContent || '{}');
  const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[char]);
  const tabMeta = {
    traces: { kicker: 'Request activity', title: 'Trace volume', summary: 'requests captured' },
    logs: { kicker: 'Structured events', title: 'Log volume', summary: 'events captured' },
    metrics: { kicker: 'Gateway signal', title: 'Metric volume', summary: 'samples captured' },
    latency: { kicker: 'Performance signal', title: 'Request latency', summary: 'milliseconds per request' },
  };

  const tooltip = document.createElement('div');
  tooltip.className = 'observability-chart-tooltip';
  tooltip.setAttribute('role', 'status');
  tooltip.setAttribute('aria-live', 'polite');
  tooltip.hidden = true;
  chartContainer.appendChild(tooltip);

  const hideTooltip = () => {
    tooltip.hidden = true;
    chart.querySelector('.observability-chart-crosshair')?.setAttribute('visibility', 'hidden');
  };

  const showTooltip = (item, index, key, point) => {
    const rect = chart.getBoundingClientRect();
    const pointX = point.x * (rect.width / 720);
    const pointY = point.y * (rect.height / 220);
    const value = String(item.value ?? '0');
    const suffix = key === 'latency' ? ' ms' : '';
    tooltip.innerHTML = `<strong>${esc(value)}${suffix}</strong><span>${esc(item.label || `Sample ${index + 1}`)}</span>`;
    tooltip.hidden = false;
    tooltip.style.left = `${pointX}px`;
    tooltip.style.top = `${pointY}px`;
    tooltip.style.transform = pointY < 64 ? 'translate(-50%, 12px)' : 'translate(-50%, calc(-100% - 12px))';
    const crosshair = chart.querySelector('.observability-chart-crosshair');
    if (crosshair) {
      crosshair.setAttribute('x1', point.x);
      crosshair.setAttribute('x2', point.x);
      crosshair.setAttribute('visibility', 'visible');
    }
  };

  const drawChart = (key) => {
    const series = Array.isArray(chartData[key]) ? chartData[key] : [];
    const meta = tabMeta[key];
    document.getElementById('observability-chart-kicker').textContent = meta.kicker;
    document.getElementById('observability-chart-title').textContent = meta.title;
    document.getElementById('observability-chart-value').textContent = series.length ? `${series.length} ${meta.summary}` : 'No samples yet';
    document.getElementById('observability-axis-start').textContent = series[0]?.label || '—';
    document.getElementById('observability-axis-end').textContent = series[series.length - 1]?.label || '—';
    while (chart.firstChild) chart.removeChild(chart.firstChild);
    empty.hidden = series.length > 0;
    if (!series.length) return;

    const width = 720;
    const height = 220;
    const pad = { top: 18, right: 18, bottom: 22, left: 18 };
    const max = Math.max(...series.map((item) => Number(item.value) || 0), 1);
    const x = (index) => pad.left + (index * (width - pad.left - pad.right)) / Math.max(series.length - 1, 1);
    const y = (value) => height - pad.bottom - ((Number(value) || 0) / max) * (height - pad.top - pad.bottom);
    const make = (tag, attrs) => {
      const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
      Object.entries(attrs).forEach(([name, value]) => node.setAttribute(name, value));
      return node;
    };
    [0.25, 0.5, 0.75].forEach((ratio) => chart.appendChild(make('line', { x1: pad.left, x2: width - pad.right, y1: y(max * ratio), y2: y(max * ratio), class: 'observability-grid-line' })));
    chart.appendChild(make('line', { x1: pad.left, x2: pad.left, y1: pad.top, y2: height - pad.bottom, class: 'observability-chart-crosshair', visibility: 'hidden' }));
    const points = series.map((item, index) => `${x(index)},${y(item.value)}`).join(' ');
    const area = `${pad.left},${height - pad.bottom} ${points} ${x(series.length - 1)},${height - pad.bottom}`;
    chart.appendChild(make('polygon', { points: area, class: `observability-chart-area observability-chart-area--${key}` }));
    chart.appendChild(make('polyline', { points, class: `observability-chart-line observability-chart-line--${key}` }));
    series.forEach((item, index) => {
      const point = { x: x(index), y: y(item.value) };
      const circle = make('circle', { cx: point.x, cy: point.y, r: 4, class: `observability-chart-dot observability-chart-dot--${key}` });
      const title = document.createElementNS('http://www.w3.org/2000/svg', 'title');
      title.textContent = `${item.label}: ${item.value}`;
      circle.appendChild(title);
      chart.appendChild(circle);

      const hitTarget = make('circle', { cx: point.x, cy: point.y, r: 14, class: 'observability-chart-hit-target', tabindex: '0', role: 'img', 'aria-label': `${item.label}: ${item.value}${key === 'latency' ? ' milliseconds' : ''}` });
      hitTarget.addEventListener('pointerenter', () => showTooltip(item, index, key, point));
      hitTarget.addEventListener('pointerleave', hideTooltip);
      hitTarget.addEventListener('focus', () => showTooltip(item, index, key, point));
      hitTarget.addEventListener('blur', hideTooltip);
      chart.appendChild(hitTarget);
    });
  };

  document.querySelectorAll('[data-observability-tab]').forEach((tab) => {
    tab.addEventListener('click', () => {
      document.querySelectorAll('[data-observability-tab]').forEach((item) => {
        const active = item === tab;
        item.classList.toggle('is-active', active);
        item.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      drawChart(tab.dataset.observabilityTab);
    });
  });
  drawChart('logs');

  const modalContent = document.getElementById('observability-request-content');
  const modalTitle = document.getElementById('observability-request-title');
  let lastTrigger = null;
  const openRequest = (request, trigger) => {
    lastTrigger = trigger;
    const statusClass = Number(request.status_code) >= 500 ? 'error' : (Number(request.status_code) >= 400 ? 'warn' : 'ok');
    modalTitle.textContent = `${request.method} ${request.path}`;
    modalContent.innerHTML = `<div class="observability-request-summary"><span class="observability-status observability-status--${statusClass}">${esc(request.status_code)}</span><code>${esc(request.request_id)}</code><code>trace ${esc(request.trace_id)}</code></div><div class="observability-detail-grid"><div><span>Latency</span><strong>${esc(request.duration_ms)} ms</strong></div><div><span>Captured</span><strong>${esc(request.created_at)}</strong></div><div><span>Spans</span><strong>${esc(request.spans?.length || 0)}</strong></div><div><span>Logs</span><strong>${esc(request.logs?.length || 0)}</strong></div></div><section class="observability-detail-section"><div class="observability-detail-heading"><h3>Trace waterfall</h3><span>${esc(request.trace_id || 'No trace')}</span></div>${request.spans?.length ? request.spans.map((span) => `<article class="observability-span"><div class="observability-span-marker"></div><div class="observability-span-copy"><strong>${esc(span.operation)}</strong><span>${esc(span.service)} · ${esc(span.status)}</span></div><b>${esc(span.duration_ms)} ms</b>${span.error_message ? `<p class="observability-error">${esc(span.error_message)}</p>` : ''}</article>`).join('') : '<p class="empty-state">No spans recorded for this request.</p>'}</section><section class="observability-detail-section"><div class="observability-detail-heading"><h3>Structured logs</h3><span>${esc(request.logs?.length || 0)} events</span></div>${request.logs?.length ? `<div class="observability-log-list">${request.logs.map((log) => `<div class="observability-log"><span class="observability-log-level observability-log-level--${esc(log.level)}">${esc(log.level)}</span><div><strong>${esc(log.event_name)}</strong><p>${esc(log.message)}</p></div><time>${esc(log.created_at)}</time></div>`).join('')}</div>` : '<p class="empty-state">No logs recorded for this request.</p>'}</section>`;
    modal.showModal();
  };
  document.querySelectorAll('[data-request-index]').forEach((trigger) => {
    trigger.addEventListener('click', () => openRequest(requests[Number(trigger.dataset.requestIndex)], trigger));
  });
  const closeModal = () => { modal.close(); lastTrigger?.focus(); };
  document.querySelector('.observability-modal-close')?.addEventListener('click', closeModal);
  modal.addEventListener('click', (event) => { if (event.target === modal) closeModal(); });
})();
