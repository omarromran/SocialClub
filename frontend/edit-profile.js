const profileForm = document.querySelector('#profile-form');
const pictureInput = document.querySelector('#profile-picture');
const picturePreview = document.querySelector('#profile-picture-preview');
const removePictureButton = document.querySelector('#remove-profile-picture');
const removePictureValue = document.querySelector('#remove-profile-picture-value');
const message = document.querySelector('.message');

pictureInput?.addEventListener('change', () => {
  const [file] = pictureInput.files;
  if (!file) return;
  removePictureValue.value = '0';
  picturePreview.src = URL.createObjectURL(file);
  picturePreview.hidden = false;
  removePictureButton.hidden = false;
});

removePictureButton?.addEventListener('click', () => {
  pictureInput.value = '';
  removePictureValue.value = '1';
  picturePreview.removeAttribute('src');
  picturePreview.hidden = true;
  removePictureButton.hidden = true;
});

profileForm?.addEventListener('submit', (event) => {
  const values = Object.fromEntries(new FormData(profileForm));
  const validationError = SocialClubValidation.profile(values);
  if (validationError) {
    event.preventDefault();
    message.textContent = validationError;
  }
});
