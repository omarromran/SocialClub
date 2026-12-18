(function () {
  let dialog = document.getElementById('share-modal');
  if (!dialog && document.querySelector('.share-trigger')) {
    dialog = document.createElement('dialog'); dialog.id = 'share-modal'; dialog.className = 'share-modal';
    dialog.innerHTML = '<form method="post" action="share-actions.php" id="share-form"><input type="hidden" name="csrf" value="' + (document.querySelector('input[name="csrf"]')?.value || '') + '"><input type="hidden" name="post_id" id="share-post-id"><header class="share-modal__header"><div><p class="eyebrow">Send privately</p><h2>Share this post</h2></div><button type="button" class="icon-button" data-share-close aria-label="Close share dialog">×</button></header><label class="field">Search people<input type="search" id="share-search" placeholder="Search by username"></label><div class="share-targets" id="share-targets"><p class="share-empty">Loading people…</p></div><p class="share-status" id="share-status" role="status"></p><footer class="share-modal__actions"><button type="button" class="btn btn--outline" data-share-close>Cancel</button><button type="submit" class="btn" id="share-submit" disabled>Share post</button></footer></form>';
    document.body.appendChild(dialog);
  }
  const form = document.getElementById('share-form');
  if (!dialog || !form) return;
  const targets = document.getElementById('share-targets');
  const search = document.getElementById('share-search');
  const submit = document.getElementById('share-submit');
  let people = [];
  const draw = () => {
    const q = search.value.trim().toLowerCase();
    const visible = people.filter((p) => p.username.toLowerCase().includes(q));
    targets.innerHTML = visible.length ? visible.map((p) => '<label class="share-target"><input type="checkbox" name="recipients[]" value="' + p.id + '"><span class="share-target__avatar">' + p.username.charAt(0).toUpperCase() + '</span><span><strong>@' + p.username + '</strong><small>Send this post privately</small></span></label>').join('') : '<p class="share-empty">No people found.</p>';
    targets.querySelectorAll('input').forEach((input) => input.addEventListener('change', () => { submit.disabled = !targets.querySelector('input:checked'); }));
  };
  const close = () => { dialog.close(); form.reset(); submit.disabled = true; };
  document.querySelectorAll('.share-trigger').forEach((button) => button.addEventListener('click', async () => {
    document.getElementById('share-post-id').value = button.dataset.sharePostId;
    document.getElementById('share-status').textContent = '';
    dialog.showModal(); search.focus();
    if (!people.length) { try { const response = await fetch('share-targets.php', {headers: {Accept: 'application/json'}}); people = (await response.json()).targets || []; draw(); } catch (e) { targets.innerHTML = '<p class="share-empty">Could not load people.</p>'; } }
  }));
  search.addEventListener('input', draw);
  dialog.querySelectorAll('[data-share-close]').forEach((button) => button.addEventListener('click', close));
  form.addEventListener('submit', async (event) => {
    event.preventDefault(); submit.disabled = true;
    const status = document.getElementById('share-status'); status.textContent = 'Sharing…';
    try { const response = await fetch(form.getAttribute('action'), {method: 'POST', body: new FormData(form), headers: {Accept: 'application/json'}}); const result = await response.json(); if (!response.ok) throw new Error(result.error || 'Unable to share.'); status.textContent = 'Shared successfully.'; setTimeout(close, 700); } catch (error) { status.textContent = error.message; submit.disabled = false; }
  });
})();
