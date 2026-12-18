(() => {
  const saved = localStorage.getItem('socialclub-theme');
  const systemDark = window.matchMedia?.('(prefers-color-scheme: dark)').matches;
  const theme = saved === 'dark' || saved === 'light' ? saved : (saved === 'system' ? (systemDark ? 'dark' : 'light') : 'light');
  document.documentElement.dataset.theme = theme;
  document.documentElement.dataset.themeMode = theme;
})();
