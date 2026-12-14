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
