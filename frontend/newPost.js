const form = document.querySelector('#new-post-form');
const preview = document.querySelector('#media-preview');
const altField = document.querySelector('.media-alt-field');
const mediaInput = form?.querySelector('input[name="media"]');
const message = form?.querySelector('.message');
const limits = { image: 5 * 1024 * 1024, video: 25 * 1024 * 1024 };

mediaInput?.addEventListener('change', () => {
  const file = mediaInput.files[0];
  if (!file) {
    preview.textContent = '';
    altField.hidden = true;
    return;
  }
  const kind = file.type.startsWith('image/') ? 'image' : 'video';
  const allowed = kind === 'image'
    ? ['image/jpeg', 'image/png', 'image/gif', 'image/webp']
    : ['video/mp4', 'video/webm'];
  if (!allowed.includes(file.type) || file.size > limits[kind]) {
    mediaInput.value = '';
    preview.textContent = 'Choose a valid photo or video within ' + (kind === 'image' ? '5 MB.' : '25 MB.');
    return;
  }
  preview.textContent = file.name + ' · ' + (file.size / 1024 / 1024).toFixed(2) + ' MB';
  altField.hidden = kind !== 'image';
});

form?.addEventListener('submit', (event) => {
  const data = new FormData(form);
  const caption = String(data.get('caption') || '').trim();
  const hasFile = Boolean(mediaInput?.files.length);
  if (!caption && !hasFile) {
    event.preventDefault();
    message.textContent = 'Write something or add an attachment before posting.';
  } else if (caption.length > 5000) {
    event.preventDefault();
    message.textContent = 'Posts must be 5000 characters or fewer.';
  } else {
    const submit = form.querySelector('button[type="submit"]');
    submit.disabled = true;
    submit.textContent = 'Posting…';
  }
});
