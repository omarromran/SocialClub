<?php $currentPage = basename($_SERVER['SCRIPT_NAME']); ?>
<aside class="app-aside">
  <a class="app-brand" href="index.php">The Social Club</a>
  <nav class="app-nav" aria-label="Main navigation">
    <a class="app-nav__link<?= $currentPage === 'index.php' ? ' is-active' : '' ?>" data-nav-id="for-you" href="index.php"><span class="app-nav__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 11 9-8 9 8v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg></span><span class="app-nav__label">For you</span></a>
    <?php if (featureEnabled('posting')): ?><a class="app-nav__link<?= $currentPage === 'newPost.php' ? ' is-active' : '' ?>" data-nav-id="add-post" href="newPost.php"><span class="app-nav__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></span><span class="app-nav__label">Add post</span></a><?php endif; ?>
    <?php if (featureEnabled('search')): ?><a class="app-nav__link<?= $currentPage === 'search.php' ? ' is-active' : '' ?>" data-nav-id="search" href="search.php"><span class="app-nav__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 5 5"/></svg></span><span class="app-nav__label">Search</span></a><?php endif; ?>
    <?php if (featureEnabled('messaging')): ?><a class="app-nav__link<?= $currentPage === 'messages.php' ? ' is-active' : '' ?>" data-nav-id="messages" href="messages.php"><span class="app-nav__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5.5h18v13H3z"/><path d="m3 6 9 7 9-7"/></svg></span><span class="app-nav__label">Messages</span></a><?php endif; ?>
    <a class="app-nav__link<?= $currentPage === 'activity.php' ? ' is-active' : '' ?>" data-nav-id="activity" href="activity.php"><span class="app-nav__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7-4.5-7-10a4 4 0 0 1 7-2.5A4 4 0 0 1 19 10c0 5.5-7 10-7 10z"/></svg></span><span class="app-nav__label">Activity</span></a>
    <a class="app-nav__link<?= $currentPage === 'profile.php' ? ' is-active' : '' ?>" data-nav-id="profile" href="profile.php"><span class="app-nav__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="3.5"/></svg></span><span class="app-nav__label">Profile</span></a>
    <form method="post" action="logout.php" class="nav-logout-form">
      <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
      <button class="btn btn--outline" type="submit">Log out</button>
    </form>
    <button class="theme-toggle app-theme-toggle" type="button" data-theme-toggle aria-label="Switch theme">&#9684;</button>
  </nav>
</aside>
