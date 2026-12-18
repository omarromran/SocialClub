(function () {
  const csrf = document.querySelector('input[name="csrf"]')?.value;
  if (!csrf || !('IntersectionObserver' in window)) return;
  const seen = new Set();
  const observer = new IntersectionObserver((entries) => entries.forEach((entry) => {
    if (!entry.isIntersecting || seen.has(entry.target.id)) return;
    seen.add(entry.target.id);
    fetch('view-actions.php', {method: 'POST', headers: {Accept: 'application/json'}, body: new URLSearchParams({csrf, post_id: entry.target.id.replace('post-', '')})}).catch(() => {});
  }), {threshold: .6});
  document.querySelectorAll('.post-card[id^="post-"]').forEach((card) => observer.observe(card));
})();
