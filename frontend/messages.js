document.querySelector('#new-message-btn')?.addEventListener('click', () => {
  const recipient = document.querySelector('input[name="with"]');
  recipient?.focus();
});
