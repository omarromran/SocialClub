const themes = ['light', 'dark'];
const legacyThemeMap = { 'sleek-dark': 'dark', 'forest-crimson': 'dark', 'mocha-gold': 'dark', 'tech-saas': 'light', ocean: 'light' };
const savedTheme = localStorage.getItem('socialclub-theme');
const prefersDark = typeof window.matchMedia === 'function' && window.matchMedia('(prefers-color-scheme: dark)').matches;
const migratedTheme = savedTheme === 'system' ? (prefersDark ? 'dark' : 'light') : legacyThemeMap[savedTheme];
const initialTheme = themes.includes(savedTheme) ? savedTheme : (migratedTheme || 'light');

const applyTheme = (theme, persist = true) => {
  if (!themes.includes(theme)) return;
  document.documentElement.dataset.theme = theme;
  document.documentElement.dataset.themeMode = theme;
  if (persist) localStorage.setItem('socialclub-theme', theme);
  document.querySelectorAll('[data-theme-choice]').forEach((choice) => {
    choice.setAttribute('aria-checked', String(choice.dataset.themeChoice === theme));
    if ('checked' in choice) choice.checked = choice.dataset.themeChoice === theme;
  });
  document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
    const nextTheme = theme === 'dark' ? 'light' : 'dark';
    button.setAttribute('aria-label', 'Switch to ' + nextTheme + ' mode');
    button.setAttribute('title', 'Switch to ' + nextTheme + ' mode');
  });
  document.dispatchEvent(new CustomEvent('socialclub:themechange', { detail: { mode: theme, theme } }));
};

if (savedTheme && savedTheme !== initialTheme) localStorage.setItem('socialclub-theme', initialTheme);
applyTheme(initialTheme, false);
document.querySelectorAll('[data-theme-choice]').forEach((choice) => choice.addEventListener('click', () => applyTheme(choice.dataset.themeChoice)));
document.querySelectorAll('[data-theme-toggle]').forEach((button) => button.addEventListener('click', () => {
  const current = document.documentElement.dataset.themeMode || 'light';
  applyTheme(themes[(themes.indexOf(current) + 1) % themes.length]);
}));
