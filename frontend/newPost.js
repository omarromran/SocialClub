const form = document.querySelector('#new-post-form');

form?.addEventListener('submit', (event) => {
  event.preventDefault();
  const values = Object.fromEntries(new FormData(form));
  const validationError = SocialClubValidation.systemPost(values);
  const status = form.querySelector('.message') || document.createElement('p');
  status.className = 'message';
  if (!status.parentElement) form.appendChild(status);
  status.textContent = validationError || 'TODO: PHP will save this post.';
});
