document.querySelectorAll('.comment-toggle').forEach((button) => {
  button.addEventListener('click', () => {
    const comments = document.getElementById(button.getAttribute('aria-controls'));
    if (!comments) return;
    const open = !comments.hidden;
    const card = button.closest('.post-card');
    const beforeTop = card?.getBoundingClientRect().top ?? 0;
    comments.hidden = open;
    button.setAttribute('aria-expanded', String(!open));
    button.setAttribute('aria-label', open ? 'View comments' : 'Hide comments');
    button.setAttribute('title', open ? 'View comments' : 'Hide comments');
    // Preserve the card's viewport position while the in-flow panel changes
    // height, so opening comments never throws the reader to the top.
    window.requestAnimationFrame(() => {
      const afterTop = card?.getBoundingClientRect().top ?? beforeTop;
      window.scrollBy(0, afterTop - beforeTop);
    });
  });
});

document.querySelectorAll('form[action="post-actions.php"]').forEach((form) => {
  const action = form.querySelector('input[name="post_action"]')?.value;
  if (!['like', 'comment'].includes(action)) return;
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const submit = form.querySelector('button[type="submit"]');
    const card = form.closest('.post-card');
    const commentInput = form.querySelector('input[name="comment"]');
    if (submit) submit.disabled = true;
    try {
      const response = await fetch(form.getAttribute('action'), {
        method: 'POST',
        body: new FormData(form),
        headers: {Accept: 'application/json'},
      });
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error(data.error || 'Unable to update this post.');
      const actions = card?.querySelector('.post-card__actions');
      const likeForm = actions?.querySelector('form input[name="post_action"][value="like"]')?.closest('form');
      const likeButton = likeForm?.querySelector('button');
      if (likeButton) {
        likeButton.classList.toggle('is-liked', data.liked);
        likeButton.setAttribute('aria-label', data.liked ? 'Unlike' : 'Like');
        likeButton.setAttribute('title', data.liked ? 'Unlike' : 'Like');
        likeButton.querySelector('span').textContent = String(data.like_count);
      }
      const commentButton = actions?.querySelector('.comment-toggle');
      if (commentButton) commentButton.querySelector('span').textContent = String(data.comment_count);
      if (action === 'comment' && commentInput) {
        const comments = form.closest('.post-card__comments');
        const item = document.createElement('p');
        const author = document.createElement('strong');
        author.textContent = data.username;
        item.append(author, document.createTextNode(`: ${commentInput.value}`));
        comments?.insertBefore(item, form);
        commentInput.value = '';
      }
    } catch (error) {
      window.alert(error.message);
    } finally {
      if (submit) submit.disabled = false;
    }
  });
});

document.querySelectorAll('.post-delete-form').forEach((form) => {
  form.addEventListener('submit', (event) => {
    if (!window.confirm('Delete this post? This action cannot be undone.')) {
      event.preventDefault();
    }
  });
});

document.querySelectorAll('.report-form').forEach((form) => {
  const trigger = form.querySelector('.report-trigger');
  const dialog = form.querySelector('.report-modal');
  const firstField = dialog?.querySelector('select');
  if (!trigger || !dialog) return;
  const close = () => {
    dialog.hidden = true;
    trigger.focus();
  };
  trigger.addEventListener('click', () => {
    dialog.hidden = false;
    firstField?.focus();
  });
  dialog.querySelectorAll('[data-report-close]').forEach((button) => button.addEventListener('click', close));
  dialog.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') close();
  });
});
