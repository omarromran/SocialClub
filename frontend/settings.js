const showStatus = (element, text) => { if (element) element.textContent = text; };

async function submitSettings(form, action, status, fields) {
  const button = form.querySelector('button[type="submit"]');
  button.disabled = true;
  showStatus(status, 'Working...');
  try {
    const body = new URLSearchParams({ action, csrf: form.dataset.csrf });
    fields.forEach((name) => body.set(name, form.elements[name].value));
    const response = await fetch(form.action, {
      method: 'POST',
      headers: { Accept: 'application/json' },
      body,
    });
    const data = await response.json();
    if (!response.ok) throw new Error(data.error || 'Unable to complete request.');
    showStatus(status, data.message || 'Done.');
    if (action === 'feedback') form.reset();
    if (action === 'delete_account' && data.redirect) window.location.href = data.redirect;
  } catch (error) {
    showStatus(status, error.message);
  } finally {
    if (action !== 'delete_account') button.disabled = false;
  }
}

document.querySelector('#private-account')?.addEventListener('change', async (event) => {
  const checkbox = event.target;
  try {
    const response = await fetch('settings.php', {
      method: 'POST',
      headers: { Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ action: 'privacy', is_private: checkbox.checked ? '1' : '0', csrf: checkbox.dataset.csrf }),
    });
    const data = await response.json();
    if (!response.ok) throw new Error(data.error || 'Unable to update privacy.');
    showStatus(document.querySelector('#privacy-status'), checkbox.checked ? 'Your account is private.' : 'Your account is public.');
  } catch (error) {
    checkbox.checked = !checkbox.checked;
    showStatus(document.querySelector('#privacy-status'), error.message);
  }
});

document.querySelector('#password-form')?.addEventListener('submit', (event) => {
  event.preventDefault();
  submitSettings(event.currentTarget, 'change_password', document.querySelector('#password-status'), ['currentPassword', 'newPassword', 'confirmPassword']);
});

document.querySelector('#feedback-form')?.addEventListener('submit', (event) => {
  event.preventDefault();
  submitSettings(event.currentTarget, 'feedback', document.querySelector('#feedback-status'), ['category', 'message']);
});

const deletion = document.querySelector('#delete-account-form');
const deletionButton = deletion?.querySelector('button[type="submit"]');
const updateDeleteState = () => {
  if (deletionButton) deletionButton.disabled = !(deletion.elements.password.value && deletion.elements.confirmation.value === 'DELETE');
};
deletion?.addEventListener('input', updateDeleteState);
deletion?.addEventListener('submit', (event) => {
  event.preventDefault();
  if (confirm('Permanently delete your account and all its data?')) submitSettings(event.currentTarget, 'delete_account', document.querySelector('#delete-status'), ['password', 'confirmation']);
});

document.querySelectorAll('.password-toggle').forEach((button) => button.addEventListener('click', () => {
  const input = document.querySelector(`[name="${button.dataset.target}"]`);
  if (!input) return;
  const visible = input.type === 'password';
  input.type = visible ? 'text' : 'password';
  button.textContent = visible ? 'Hide' : 'Show';
  button.setAttribute('aria-pressed', String(visible));
}));

const settingsLinks = [...document.querySelectorAll('.settings-nav a[href^="#"]')];
const updateSettingsNav = () => {
  const activeId = window.location.hash.slice(1) || 'account';
  settingsLinks.forEach((link) => {
    if (link.getAttribute('href') === `#${activeId}`) link.setAttribute('aria-current', 'page');
    else link.removeAttribute('aria-current');
  });
};
if (!window.location.hash) window.history.replaceState(null, '', window.location.pathname + window.location.search + '#account');
window.addEventListener('hashchange', updateSettingsNav);
updateSettingsNav();
