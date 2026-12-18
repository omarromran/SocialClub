const insightsModal = document.querySelector('#admin-insights-modal');
const insightsStatus = document.querySelector('#admin-insights-status');
const insightsContent = document.querySelector('#admin-insights-content');
const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));
const genreName = (value) => String(value || 'general').replace(/(^|_)\w/g, (part) => part.toUpperCase()).replace('_', ' ');
const listItems = (items, render, empty) => items.length ? items.map(render).join('') : '<li>' + empty + '</li>';
const renderInsights = (data) => {
  const scores = listItems(data.scores, (row) => '<li class="genre-score-row"><div><span>' + escapeHtml(genreName(row.genre)) + '</span><strong>' + Number(row.score).toFixed(2) + '</strong></div><meter min="0" max="100" value="' + Math.max(0, Math.min(100, Number(row.score))) + '"></meter></li>', 'No genre scores yet.');
  const posts = listItems(data.posts, (row) => '<li><strong>' + escapeHtml(genreName(row.genre)) + '</strong><span>' + escapeHtml(row.content || '[Media post]') + '</span><small>' + row.likes + ' likes · ' + row.comments + ' comments · ' + row.shares + ' shares</small></li>', 'No posts.');
  const interactions = listItems(data.interactions, (row) => '<li><strong class="interaction-badge interaction-badge--' + escapeHtml(row.interaction) + '">' + escapeHtml(row.interaction) + '</strong><span>' + escapeHtml(genreName(row.genre)) + ' · ' + escapeHtml(row.content || '[Media post]') + '</span><small>' + escapeHtml(row.created_at) + '</small></li>', 'No interactions yet.');
  insightsContent.innerHTML = '<div class="admin-insights-summary"><strong>@' + escapeHtml(data.user.username) + '</strong><span>' + escapeHtml(data.user.email) + '</span></div><div class="admin-insights-grid"><section><h3>Genre scores</h3><ul>' + scores + '</ul></section><section><h3>Posts</h3><ul>' + posts + '</ul></section></div><section><h3>Recent interactions</h3><ul>' + interactions + '</ul></section>';
};
document.querySelectorAll('[data-insights-user]').forEach((button) => button.addEventListener('click', async () => {
  insightsModal.showModal(); insightsStatus.textContent = 'Loading insights…'; insightsContent.replaceChildren();
  try { const response = await fetch('admin-user-insights.php?user_id=' + encodeURIComponent(button.dataset.insightsUser), {headers: {Accept: 'application/json'}}); const data = await response.json(); if (!response.ok) throw new Error(data.error || 'Unable to load insights.'); insightsStatus.textContent = ''; renderInsights(data); } catch (error) { insightsStatus.textContent = error.message; }
}));
document.querySelector('[data-insights-close]')?.addEventListener('click', () => insightsModal.close());
insightsModal?.addEventListener('click', (event) => { if (event.target === insightsModal) insightsModal.close(); });
