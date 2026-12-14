const showStatus = (element, text) => { if (element) element.textContent = text; };

document.querySelector('#private-account')?.addEventListener('change', (event) => {
  showStatus(document.querySelector('#privacy-status'), `TODO: PHP will save this setting (${event.target.checked ? 'private' : 'public'}).`);
});
document.querySelector('#password-form')?.addEventListener('submit', (event) => {
  event.preventDefault();
  const values = Object.fromEntries(new FormData(event.currentTarget));
  showStatus(document.querySelector('#password-status'), SocialClubValidation.passwordChange(values) || 'TODO: PHP will update the password.');
});
document.querySelector('#feedback-form')?.addEventListener('submit', (event) => {
  event.preventDefault();
  const values = Object.fromEntries(new FormData(event.currentTarget));
  showStatus(document.querySelector('#feedback-status'), SocialClubValidation.feedback(values) || 'TODO: PHP will submit feedback.');
});
document.querySelector('#logout-button')?.addEventListener('click', () => {
  showStatus(document.querySelector('#logout-status'), 'TODO: PHP will handle sign out.');
});
document.querySelector('#delete-account-form')?.addEventListener('submit', (event) => {
  event.preventDefault();
  const values = Object.fromEntries(new FormData(event.currentTarget));
  showStatus(document.querySelector('#delete-status'), SocialClubValidation.deleteAccount(values) || 'TODO: PHP will handle account deletion.');
});
