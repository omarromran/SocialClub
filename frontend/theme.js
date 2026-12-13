const themes = ['sleek-dark', 'tech-saas', 'ocean', 'mocha-gold', 'forest-crimson'];
const savedTheme = localStorage.getItem('socialclub-theme');
const initialTheme = themes.includes(savedTheme) ? savedTheme : 'tech-saas';

const applyTheme = (theme, persist = true) => {
  if (!themes.includes(theme)) return;
  document.documentElement.dataset.theme = theme;
  if (persist) localStorage.setItem('socialclub-theme', theme);
  document.querySelectorAll('[data-theme-choice]').forEach((choice) => {
    choice.setAttribute('aria-checked', String(choice.dataset.themeChoice === theme));
  });
  const nextTheme = themes[(themes.indexOf(theme) + 1) % themes.length];
  document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
    button.setAttribute('aria-label', `Switch to ${nextTheme} theme`);
    button.setAttribute('title', `Switch to ${nextTheme} theme`);
  });
};

applyTheme(initialTheme, false);
document.querySelectorAll('[data-theme-choice]').forEach((choice) => choice.addEventListener('click', () => applyTheme(choice.dataset.themeChoice)));
document.querySelectorAll('[data-theme-toggle]').forEach((button) => button.addEventListener('click', () => {
  const current = document.documentElement.dataset.theme;
  applyTheme(themes[(themes.indexOf(current) + 1) % themes.length]);
}));
