const welcome = document.querySelector('#welcome');

// PHP renders the signed-in user; keep a static fallback for an empty template.
if (welcome && !welcome.textContent.trim()) {
  welcome.textContent = 'Welcome to The Social Club';
}
