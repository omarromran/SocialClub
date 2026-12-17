const form = document.querySelector('#new-post-form');
const preview = document.querySelector('#media-preview');
const altField = document.querySelector('.media-alt-field');
const linkField = document.querySelector('input[name="link_url"]');
const inputs = [...document.querySelectorAll('input[type="file"]')];
const message = form?.querySelector('.message');
const limits = { image: 5 * 1024 * 1024, video: 25 * 1024 * 1024 };
const clearOther = (current) => inputs.forEach(input => { if (input !== current) input.value = ''; });
inputs.forEach(input => input.addEventListener('change', () => {
  clearOther(input); const file = input.files[0]; if (!file) { preview.textContent = ''; altField.hidden = true; return; }
  const kind = input.dataset.mediaKind; const allowed = kind === 'image' ? ['image/jpeg','image/png','image/gif','image/webp'] : ['video/mp4','video/webm'];
  if (!allowed.includes(file.type) || file.size > limits[kind]) { input.value=''; preview.textContent = `Choose a valid ${kind} within ${kind === 'image' ? '5 MB' : '25 MB'}.`; return; }
  if (linkField) linkField.value = ''; preview.textContent = `${file.name} · ${(file.size / 1024 / 1024).toFixed(2)} MB`; altField.hidden = kind !== 'image';
}));
linkField?.addEventListener('input', () => { if (linkField.value) { inputs.forEach(input => input.value=''); altField.hidden=true; preview.textContent='Link attachment selected.'; } });
form?.addEventListener('submit', (event) => {
  const data = new FormData(form); const caption = String(data.get('caption') || '').trim(); const hasFile = inputs.some(input => input.files.length); const hasLink = String(data.get('link_url') || '').trim();
  if (!caption && !hasFile && !hasLink) { event.preventDefault(); message.textContent = 'Write something or add an attachment before posting.'; }
  else if (caption.length > 5000) { event.preventDefault(); message.textContent = 'Posts must be 5000 characters or fewer.'; }
  else { form.querySelector('button[type="submit"]').disabled = true; form.querySelector('button[type="submit"]').textContent = 'Posting…'; }
});
