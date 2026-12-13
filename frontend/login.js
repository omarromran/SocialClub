const form = document.querySelector('#login-form');
const message = document.querySelector('.message');

form?.addEventListener('submit', (event) => {
  const values = Object.fromEntries(new FormData(form));
  const validationError = SocialClubValidation.login(values);
  if (validationError) {
    event.preventDefault();
    message.textContent = validationError;
  }
});
