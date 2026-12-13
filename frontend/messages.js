const conversationsList = document.querySelector('#conversations-list');
const messageStatus = document.querySelector('#modal-search-status');
const modal = document.querySelector('#new-message-modal');

// TODO: PHP will render conversations, threads, search results, and message delivery.
if (conversationsList) {
  conversationsList.innerHTML = '<li class="dm-empty-state"><strong>No messages yet</strong><p>TODO: PHP will render your conversations.</p></li>';
}

const closeModal = () => { if (modal) modal.hidden = true; };
document.querySelector('#new-message-btn')?.addEventListener('click', () => { modal.hidden = false; });
document.querySelector('#placeholder-new-btn')?.addEventListener('click', () => { modal.hidden = false; });
document.querySelector('#modal-close-btn')?.addEventListener('click', closeModal);
document.querySelector('#modal-backdrop')?.addEventListener('click', closeModal);
document.querySelector('#message-form')?.addEventListener('submit', (event) => {
  event.preventDefault();
  if (messageStatus) messageStatus.textContent = 'TODO: PHP will send this message.';
});
