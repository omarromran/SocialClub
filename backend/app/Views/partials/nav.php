<?php
$currentPage = basename($_SERVER['SCRIPT_NAME']);
$routeAliases = [
    'activity' => 'activity.php',
    'messages' => 'messages.php',
    'profile' => 'profile.php',
    'search' => 'search.php',
    'new-post' => 'newPost.php',
    'post' => 'post.php',
];
$requestSlug = basename(trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/'));
if (isset($routeAliases[$requestSlug])) {
    $currentPage = $routeAliases[$requestSlug];
}
?>
<aside class="app-aside">
  <a class="app-brand" href="index.php">The Social Club</a>
  <nav class="app-nav" aria-label="Main navigation">
    <a class="app-nav__link<?= $currentPage === 'index.php' ? ' is-active' : '' ?>" data-nav-id="for-you" href="index.php"><span class="app-nav__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 11 9-8 9 8v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg></span><span class="app-nav__label">For you</span></a>
    <?php if (featureEnabled('posting')): ?><a class="app-nav__link<?= $currentPage === 'newPost.php' ? ' is-active' : '' ?>" data-nav-id="add-post" href="newPost.php"><span class="app-nav__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></span><span class="app-nav__label">Add post</span></a><?php endif; ?>
    <?php if (featureEnabled('search')): ?><a class="app-nav__link<?= $currentPage === 'search.php' ? ' is-active' : '' ?>" data-nav-id="search" href="search.php"><span class="app-nav__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 5 5"/></svg></span><span class="app-nav__label">Search</span></a><?php endif; ?>
    <?php if (featureEnabled('messaging')): ?><a class="app-nav__link<?= $currentPage === 'messages.php' ? ' is-active' : '' ?>" data-nav-id="messages" href="messages.php"><span class="app-nav__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5.5h18v13H3z"/><path d="m3 6 9 7 9-7"/></svg></span><span class="app-nav__label">Messages</span></a><?php endif; ?>
    <a class="app-nav__link<?= $currentPage === 'activity.php' ? ' is-active' : '' ?>" data-nav-id="activity" href="activity.php"><span class="app-nav__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9z"/><path d="M10 21h4"/></svg></span><span class="app-nav__label">My Notifications</span></a>
    <a class="app-nav__link<?= $currentPage === 'profile.php' ? ' is-active' : '' ?>" data-nav-id="profile" href="profile.php"><span class="app-nav__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="3.5"/></svg></span><span class="app-nav__label">Profile</span></a>
    <form method="post" action="logout.php" class="nav-logout-form">
      <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
      <button class="btn btn--outline" type="submit">Log out</button>
    </form>
    <button class="theme-toggle app-theme-toggle" type="button" data-theme-toggle aria-label="Switch theme">&#9684;</button>
  </nav>
</aside>
<script>
(() => {
  const path = window.location.pathname.toLowerCase().replace(/\/+$/, '');
  const page = path.endsWith('/activity') || path.endsWith('/activity.php') ? 'activity'
    : path.endsWith('/messages') || path.endsWith('/messages.php') ? 'messages'
    : path.endsWith('/profile') || path.endsWith('/profile.php') ? 'profile'
    : path.endsWith('/search') || path.endsWith('/search.php') ? 'search'
    : path.endsWith('/new-post') || path.endsWith('/newpost.php') ? 'add-post'
    : path.endsWith('/post') || path.endsWith('/post.php') ? 'post'
    : 'for-you';
  document.querySelectorAll('.app-nav__link').forEach((link) => {
    const active = link.dataset.navId === page;
    link.classList.toggle('is-active', active);
    if (active) link.setAttribute('aria-current', 'page');
    else link.removeAttribute('aria-current');
  });
})();
</script>
