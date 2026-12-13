// PHP renders the signed-in username; keep a placeholder only when it is empty.
const profileUser = document.querySelector('#profile-user');
const profileBio = document.querySelector('#profile-bio');
if (profileUser && !profileUser.textContent.trim()) profileUser.textContent = '@username';
if (profileBio && !profileBio.textContent.trim()) profileBio.textContent = 'Your profile bio will appear here.';

const modal = document.querySelector('#profile-modal');
const modalTitle = document.querySelector('#profile-modal-title');
const modalStatus = document.querySelector('#profile-modal-status');
const closeModal = () => { if (modal) modal.hidden = true; };
document.querySelectorAll('[data-modal-close]').forEach((button) => button.addEventListener('click', closeModal));
document.querySelector('#followers-button')?.addEventListener('click', () => {
  modalTitle.textContent = 'Followers';
  modalStatus.textContent = 'TODO: PHP will render followers.';
  modal.hidden = false;
});
document.querySelector('#following-button')?.addEventListener('click', () => {
  modalTitle.textContent = 'Following';
  modalStatus.textContent = 'TODO: PHP will render followed accounts.';
  modal.hidden = false;
});
