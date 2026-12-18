<?php
require_once __DIR__ . '/../backend/app/Models/auth.php';
require_once __DIR__ . '/../backend/app/Models/recommendation.php';
require_once __DIR__ . '/../backend/app/Models/recommender.php';
$user = requireLogin();
$db = getDB();
$postId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;

$postQuery = $db->prepare(
    'SELECT p.id, p.user_id, p.content, p.genre, p.created_at, p.media_url, p.media_type, p.media_mime, p.media_alt, p.link_url, p.link_title, p.link_domain, u.username, u.avatar,
        (SELECT COUNT(*) FROM likes l INNER JOIN users like_user ON like_user.id = l.user_id WHERE l.post_id = p.id AND like_user.status = "active") AS like_count,
        (SELECT COUNT(*) FROM comments c INNER JOIN users comment_user ON comment_user.id = c.user_id WHERE c.post_id = p.id AND c.is_removed = 0 AND comment_user.status = "active") AS comment_count,
        (SELECT COUNT(*) FROM shares s INNER JOIN users share_user ON share_user.id = s.user_id WHERE s.post_id = p.id AND share_user.status = "active") AS share_count,
        EXISTS(SELECT 1 FROM likes own_l WHERE own_l.post_id = p.id AND own_l.user_id = ?) AS liked
     FROM posts p INNER JOIN users u ON u.id = p.user_id
     WHERE p.id = ? AND p.is_hidden = 0 AND p.is_removed = 0 AND u.status = ? LIMIT 1'
);
$postQuery->execute([$user['id'], $postId, 'active']);
$post = $postQuery->fetch();

if (!$post) {
    http_response_code(404);
    exit('Post not found.');
}
if (!canViewUserContent((int) $user['id'], (int) $post['user_id'])) {
    http_response_code(403);
    exit('This account is private. Follow the account to view this post.');
}

$commentQuery = $db->prepare(
    'SELECT c.id, c.content, c.created_at, u.username, u.avatar
     FROM comments c INNER JOIN users u ON u.id = c.user_id
     WHERE c.post_id = ? AND c.is_removed = 0 AND u.status = "active" ORDER BY c.created_at ASC'
);
$commentQuery->execute([$post['id']]);
$comments = $commentQuery->fetchAll();
$similarPosts = featureEnabled('recommendations') ? getSimilarPosts((int) $post['id']) : [];
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&family=Space+Grotesk:wght@700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/tokens.css?v=3"><link rel="stylesheet" href="assets/css/base.css?v=3"><link rel="stylesheet" href="assets/css/components.css?v=4"><link rel="stylesheet" href="assets/css/layout.css?v=3"><link rel="stylesheet" href="assets/css/post.css?v=1"><link rel="stylesheet" href="assets/css/media-posts.css">
  <title>Post by <?= e($post['username']) ?> · The Social Club</title>
</head>
<body>
  <div class="app-shell">
    <?php require __DIR__ . '/../backend/app/Views/partials/nav.php'; ?>
    <main class="app-main">
      <div class="single-post-page">
        <a class="post-page-back" href="javascript:history.back()">← Back</a>
        <article class="single-post-card" id="post-<?= (int) $post['id'] ?>">
          <header class="post-card__header">
            <a class="post-card__author-link" href="profile.php?user=<?= rawurlencode($post['username']) ?>">
              <?php if (avatarUrl($post['avatar'] ?? null)): ?>
                <span class="post-card__avatar post-card__avatar--image" style="background-image: url('<?= avatarUrl($post['avatar'] ?? null) ?>')" aria-hidden="true"></span>
              <?php else: ?>
                <span class="post-card__avatar" aria-hidden="true"><?= e(strtoupper(substr($post['username'], 0, 1))) ?></span>
              <?php endif; ?>
              <span><strong><?= e($post['username']) ?></strong><small><?= e(date('M j, Y · H:i', strtotime($post['created_at']))) ?></small></span>
            </a>
          </header>
          <span class="post-card__genre"><?= e(genreLabel($post['genre'] ?? 'general')) ?></span><p class="single-post-card__content"><?= renderLinkifiedText($post['content']) ?></p><?= renderPostMedia($post) ?>
          <div class="post-card__actions" aria-label="Post actions">
            <?= renderReportForm('post', (int) $post['id'], 'post.php?id=' . (int) $post['id']) ?>
            <form method="post" action="post-actions.php">
              <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>"><input type="hidden" name="action" value="like"><input type="hidden" name="return_to" value="post.php?id=<?= (int) $post['id'] ?>">
              <button class="post-icon-button<?= $post['liked'] ? ' is-liked' : '' ?>" type="submit" aria-label="<?= $post['liked'] ? 'Unlike' : 'Like' ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 8.7c0 5.4-8.8 10.2-8.8 10.2S3.2 14.1 3.2 8.7A4.7 4.7 0 0 1 12 6.1a4.7 4.7 0 0 1 8.8 2.6Z"/></svg><span><?= (int) $post['like_count'] ?></span></button>
            </form>
            <a class="post-icon-button" href="#comments" aria-label="Jump to comments"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11.5a7.5 7.5 0 0 1-8 7.5 8.7 8.7 0 0 1-3.2-.6L4 20l1.6-3.7A7.2 7.2 0 0 1 4 11.5 7.5 7.5 0 0 1 12 4a7.5 7.5 0 0 1 8 7.5Z"/></svg><span><?= (int) $post['comment_count'] ?></span></a>
            <form method="post" action="post-actions.php">
              <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>"><input type="hidden" name="action" value="share"><input type="hidden" name="return_to" value="post.php?id=<?= (int) $post['id'] ?>">
              <button class="post-icon-button" type="submit" aria-label="Share"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m21 3-7.2 18-3.4-7.4L3 10.2 21 3Z"/><path d="m10.4 13.6 4.4-4.4"/></svg><span><?= (int) $post['share_count'] ?></span></button>
            </form>
            <?php if (canDeletePost($post, $user)): ?><?= renderDeletePostForm((int) $post['id'], 'index.php') ?><?php endif; ?>
          </div>
        </article>

        <section class="single-post-comments" id="comments" aria-labelledby="comments-title">
          <h2 id="comments-title">Comments <span><?= count($comments) ?></span></h2>
          <?php foreach ($comments as $comment): ?><article class="single-comment"><strong><?= e($comment['username']) ?></strong><p><?= renderLinkifiedText($comment['content']) ?></p><?= renderReportForm('comment', (int) $comment['id'], 'post.php?id=' . (int) $post['id']) ?></article><?php endforeach; ?>
          <form class="single-comment-form" method="post" action="post-actions.php">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>"><input type="hidden" name="action" value="comment"><input type="hidden" name="return_to" value="post.php?id=<?= (int) $post['id'] ?>">
            <label class="field">Add a comment<input name="comment" maxlength="500" required placeholder="Write a thoughtful reply…"></label>
            <button class="btn" type="submit">Comment</button>
          </form>
        </section>
        <?php if ($similarPosts): ?><section class="similar-posts" aria-labelledby="similar-posts-title"><h2 id="similar-posts-title">Similar posts</h2><?php foreach ($similarPosts as $similar): ?><article class="post-card"><header class="post-card__header"><a class="post-card__author-link" href="profile.php?user=<?= rawurlencode($similar['username']) ?>"><strong><?= e($similar['username']) ?></strong></a></header><p class="post-card__content"><?= renderLinkifiedText($similar['content']) ?></p><small><?= e(number_format((float)$similar['similarity'], 2)) ?> similarity</small></article><?php endforeach; ?></section><?php endif; ?>
      </div>
    </main>
  </div>
  <script src="theme.js"></script>
  <script src="post-interactions.js?v=2"></script>
</body>
</html>
