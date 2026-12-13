const form = document.querySelector('#new-post-form');

form?.addEventListener('submit', (event) => {
  const caption = String(new FormData(form).get('caption') || '').trim();
  if (!caption) {
    event.preventDefault();
    form.querySelector('.message').textContent = 'Write something before posting.';
  } else if (caption.length > 5000) {
    event.preventDefault();
    form.querySelector('.message').textContent = 'Posts must be 5000 characters or fewer.';
  }
});
