document.querySelectorAll('.comment-toggle').forEach((button) => {
  button.addEventListener('click', () => {
    const comments = document.getElementById(button.getAttribute('aria-controls'));
    if (!comments) return;
    const open = !comments.hidden;
    comments.hidden = open;
    button.setAttribute('aria-expanded', String(!open));
    button.setAttribute('aria-label', open ? 'View comments' : 'Hide comments');
    button.setAttribute('title', open ? 'View comments' : 'Hide comments');
    if (!open) comments.querySelector('input[name="comment"]')?.focus();
  });
});

document.querySelectorAll('.post-delete-form').forEach((form) => {
  form.addEventListener('submit', (event) => {
    if (!window.confirm('Delete this post? This action cannot be undone.')) {
      event.preventDefault();
    }
  });
});
