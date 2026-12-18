document.querySelectorAll('[data-genre-modal]').forEach((trigger) => {
  const modal = document.getElementById(trigger.dataset.genreModal);
  if (!modal) return;
  trigger.addEventListener('click', () => modal.showModal());
  modal.querySelector('[data-genre-modal-close]')?.addEventListener('click', () => modal.close());
  modal.addEventListener('click', (event) => {
    if (event.target === modal) modal.close();
  });
});
