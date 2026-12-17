const showStatus = (element, text) => { if (element) element.textContent = text; };

document.querySelector('#private-account')?.addEventListener('change', async (event) => {
  const checkbox = event.target;
  try {
    const response = await fetch('settings.php', { method: 'POST', headers: { 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ action: 'privacy', is_private: checkbox.checked ? '1' : '0', csrf: checkbox.dataset.csrf }) });
    const data = await response.json();
    if (!response.ok) throw new Error(data.error || 'Unable to update privacy.');
    showStatus(document.querySelector('#privacy-status'), checkbox.checked ? 'Your account is private.' : 'Your account is public. Pending requests were accepted.');
  } catch (error) { checkbox.checked = !checkbox.checked; showStatus(document.querySelector('#privacy-status'), error.message); }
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
