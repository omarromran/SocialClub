<?php
require_once __DIR__ . '/../includes/auth.php';
$user = requireLogin();
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&family=Space+Grotesk:wght@700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/tokens.css"><link rel="stylesheet" href="assets/css/base.css"><link rel="stylesheet" href="assets/css/components.css"><link rel="stylesheet" href="assets/css/layout.css">
  <title>Home Â· The Social Club</title>
</head>
<body>
  <div class="app-shell">
    <?php require __DIR__ . '/../includes/nav.php'; ?>
    <main class="app-main"><div class="app-main__content">
      <section class="feed" aria-labelledby="page-title">
        <header class="feed-header">
          <p class="eyebrow">Your community</p><h1 id="page-title">Home</h1>
        <a class="icon-button" href="settings.php" aria-label="Open settings">âš™</a></header>
        <nav class="feed-tabs" aria-label="Feed views"><a class="feed-tab is-active" href="index.php">For you</a><a class="feed-tab" href="index.php">Following</a></nav>
        <section class="composer-card" aria-label="Create a post"><div class="composer-avatar" id="composer-avatar" aria-label="Your profile picture">?</div><div><p class="composer-prompt">Whatâ€™s happening?</p><a class="composer-action" href="newPost.php">Start a post <span>â†’</span></a></div></section>
        <section class="empty-state feed-empty" aria-live="polite"><strong id="welcome">Welcome, <?= e($user['username']) ?></strong><span>Your feed is ready for its first post.</span><a class="btn" href="newPost.php">Create your first post</a></section>
        <form method="post" action="logout.php" class="logout-form"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><button class="btn btn--outline logout-link" type="submit">Log out</button></form>
      </section>
    </div>
  </main>
  </div>
  <script src="theme.js"></script>
  <script src="index.js"></script>
</body>
</html>
