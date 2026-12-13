<?php
require_once __DIR__ . '/../includes/auth.php';
$user = requireLogin();

$postQuery = getDB()->prepare(
    'SELECT p.id, p.content, p.created_at, u.username, u.avatar,
        (SELECT COUNT(*) FROM likes l WHERE l.post_id = p.id) AS like_count,
        (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comment_count,
        (SELECT COUNT(*) FROM shares s WHERE s.post_id = p.id) AS share_count,
        EXISTS(SELECT 1 FROM likes own_l WHERE own_l.post_id = p.id AND own_l.user_id = ?) AS liked
     FROM posts p
     INNER JOIN users u ON u.id = p.user_id
     WHERE p.is_hidden = 0
     ORDER BY p.created_at DESC'
);
$postQuery->execute([$user['id']]);
$posts = $postQuery->fetchAll();
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&family=Space+Grotesk:wght@700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/tokens.css"><link rel="stylesheet" href="assets/css/base.css"><link rel="stylesheet" href="assets/css/components.css"><link rel="stylesheet" href="assets/css/layout.css">
  <title>Home · The Social Club</title>
</head>
<body>
  <div class="app-shell">
    <?php require __DIR__ . '/../includes/nav.php'; ?>
    <main class="app-main"><div class="app-main__content">
      <section class="feed" aria-labelledby="page-title">
        <header class="feed-header">
          <p class="eyebrow">Your community</p><h1 id="page-title">Home</h1>
          <a class="icon-button" href="settings.php" aria-label="Open settings">⚙</a>
        </header>
        <nav class="feed-tabs" aria-label="Feed views"><a class="feed-tab is-active" href="index.php">For you</a><a class="feed-tab" href="index.php">Following</a></nav>
        <section class="composer-card" aria-label="Create a post">
          <div class="composer-avatar" aria-label="Your profile picture"><?= e(strtoupper(substr($user['username'], 0, 1))) ?></div>
          <div><p class="composer-prompt">What’s happening?</p><a class="composer-action" href="newPost.php">Start a post <span>→</span></a></div>
        </section>
        <section class="empty-state feed-empty" aria-live="polite">
          <strong>Welcome, <?= e($user['username']) ?></strong>
          <span><?= $posts ? 'Here are the latest posts from the community.' : 'Your feed is ready for its first post.' ?></span>
          <?php if (!$posts): ?><a class="btn" href="newPost.php">Create your first post</a><?php endif; ?>
        </section>

        <?php foreach ($posts as $post): ?>
          <?php
          $commentQuery = getDB()->prepare(
              'SELECT c.content, c.created_at, u.username
               FROM comments c INNER JOIN users u ON u.id = c.user_id
               WHERE c.post_id = ? ORDER BY c.created_at ASC'
          );
          $commentQuery->execute([$post['id']]);
          $comments = $commentQuery->fetchAll();
          ?>
          <article class="post-card" id="post-<?= (int) $post['id'] ?>">
            <header class="post-card__header">
              <strong><?= e($post['username']) ?></strong>
              <time datetime="<?= e($post['created_at']) ?>"><?= e($post['created_at']) ?></time>
            </header>
            <p class="post-card__content"><?= nl2br(e($post['content'])) ?></p>
            <div class="post-card__actions">
              <form method="post" action="post-actions.php">
                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
                <input type="hidden" name="action" value="like">
                <button class="btn btn--outline" type="submit"><?= $post['liked'] ? 'Unlike' : 'Like' ?> (<?= (int) $post['like_count'] ?>)</button>
              </form>
              <span>Comments: <?= (int) $post['comment_count'] ?></span>
              <form method="post" action="post-actions.php">
                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
                <input type="hidden" name="action" value="share">
                <button class="btn btn--outline" type="submit">Share (<?= (int) $post['share_count'] ?>)</button>
              </form>
            </div>
            <div class="post-card__comments">
              <?php foreach ($comments as $comment): ?>
                <p><strong><?= e($comment['username']) ?></strong>: <?= e($comment['content']) ?></p>
              <?php endforeach; ?>
              <form method="post" action="post-actions.php">
                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
                <input type="hidden" name="action" value="comment">
                <label class="field">Add a comment<input name="comment" maxlength="500" required></label>
                <button class="btn" type="submit">Comment</button>
              </form>
            </div>
          </article>
        <?php endforeach; ?>

        <form method="post" action="logout.php" class="logout-form"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><button class="btn btn--outline logout-link" type="submit">Log out</button></form>
      </section>
    </div></main>
  </div>
  <script src="theme.js"></script>
  <script src="index.js"></script>
</body>
</html>
