<?php
require_once __DIR__ . '/../backend/app/Models/auth.php';
require_once __DIR__ . '/../backend/app/Models/recommendation.php';
require_once __DIR__ . '/../backend/app/Models/recommender.php';
$user = requireLogin();
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT); $page = $page && $page > 0 ? min($page, 1000000) : 1;

$coldStart = false;
if (featureEnabled('recommendations')) {
    $personaCheck = getDB()->prepare('SELECT interaction_count FROM user_persona WHERE user_id=?'); $personaCheck->execute([$user['id']]);
    $coldStart = (int)($personaCheck->fetchColumn() ?: 0) < 5;
    $posts = getRecommendedFeed((int)$user['id'], $page);
} else {

$postQuery = getDB()->prepare(
    'SELECT p.id, p.user_id, p.content, p.genre, p.created_at, p.media_url, p.media_type, p.media_mime, p.media_alt, p.link_url, p.link_title, p.link_domain, u.username, u.avatar,
        (SELECT COUNT(*) FROM likes l INNER JOIN users like_user ON like_user.id = l.user_id WHERE l.post_id = p.id AND like_user.status = "active") AS like_count,
        (SELECT COUNT(*) FROM comments c INNER JOIN users comment_user ON comment_user.id = c.user_id WHERE c.post_id = p.id AND c.is_removed = 0 AND comment_user.status = "active") AS comment_count,
        (SELECT COUNT(*) FROM shares s INNER JOIN users share_user ON share_user.id = s.user_id WHERE s.post_id = p.id AND share_user.status = "active") AS share_count,
        EXISTS(SELECT 1 FROM likes own_l WHERE own_l.post_id = p.id AND own_l.user_id = ?) AS liked
     FROM posts p
     INNER JOIN users u ON u.id = p.user_id
       WHERE p.is_hidden = 0 AND p.is_removed = 0 AND u.status = "active" AND u.role = "user"
       AND (u.is_private = 0 OR u.id = ? OR EXISTS (SELECT 1 FROM follows vf WHERE vf.follower_id = ? AND vf.following_id = u.id AND vf.status = "accepted"))
     ORDER BY p.created_at DESC'
);
$postQuery->execute([$user['id'], $user['id'], $user['id']]);
$posts = $postQuery->fetchAll();
}
$suggestions = featureEnabled('recommendations') ? getSuggestedUsers((int)$user['id'], 5) : [];
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&family=Space+Grotesk:wght@700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/tokens.css?v=2"><link rel="stylesheet" href="assets/css/base.css?v=2"><link rel="stylesheet" href="assets/css/components.css?v=4"><link rel="stylesheet" href="assets/css/layout.css?v=3"><link rel="stylesheet" href="assets/css/media-posts.css">
  <title>Home · The Social Club</title>
</head>
<body>
  <div class="app-shell">
    <?php require __DIR__ . '/../backend/app/Views/partials/nav.php'; ?>
    <main class="app-main"><div class="app-main__content">
      <section class="feed" aria-labelledby="page-title">
        <header class="feed-header">
          <p class="eyebrow">A little familiar, a little unexpected</p><h1 id="page-title">For you</h1>
          <a class="icon-button" href="settings.php" aria-label="Open settings">⚙</a>
        </header>
        <?php if ($coldStart): ?><p class="feed-notice" role="status">Like and follow to personalize your feed.</p><?php endif; ?>
        <?php if (featureEnabled('posting')): ?><section class="composer-card" aria-label="Create a post">
          <?php if (avatarUrl($user['avatar'] ?? null)): ?><div class="composer-avatar composer-avatar--image" aria-label="Your profile picture" style="background-image:url('<?= avatarUrl($user['avatar'] ?? null) ?>')"></div><?php else: ?><div class="composer-avatar" aria-label="Your profile picture"><?= e(strtoupper(substr($user['username'], 0, 1))) ?></div><?php endif; ?>
          <div><p class="composer-prompt">What’s happening?</p><a class="composer-action" href="newPost.php">Start a post <span>→</span></a></div>
        </section><?php endif; ?>
        <?php foreach ($posts as $post): ?>
          <?php
          $commentQuery = getDB()->prepare(
              'SELECT c.id, c.content, c.created_at, u.username
               FROM comments c INNER JOIN users u ON u.id = c.user_id
               WHERE c.post_id = ? AND c.is_removed = 0 AND u.status = "active" ORDER BY c.created_at ASC'
          );
          $commentQuery->execute([$post['id']]);
          $comments = $commentQuery->fetchAll();
          ?>
          <article class="post-card" id="post-<?= (int) $post['id'] ?>">
            <header class="post-card__header">
              <div class="post-card__author">
                <a class="post-card__author-link" href="profile.php?user=<?= rawurlencode($post['username']) ?>">
                  <?php if (avatarUrl($post['avatar'] ?? null)): ?>
                    <span class="post-card__avatar post-card__avatar--image" style="background-image: url('<?= avatarUrl($post['avatar'] ?? null) ?>')" aria-hidden="true"></span>
                  <?php else: ?>
                    <span class="post-card__avatar" aria-hidden="true"><?= e(strtoupper(substr($post['username'], 0, 1))) ?></span>
                  <?php endif; ?>
                  <strong><?= e($post['username']) ?></strong>
                  <?php if (!empty($post['reason'])): ?><small class="post-card__reason"><?= e($post['reason']) ?></small><?php endif; ?>
                </a>
              </div>
              <time datetime="<?= e($post['created_at']) ?>"><?= e($post['created_at']) ?></time>
            </header>
            <div class="post-card__content-link"><?= renderGenreControl($post, $user, 'index.php') ?><p class="post-card__content"><?= renderLinkifiedText($post['content']) ?></p></div>
            <?= renderPostMedia($post) ?>
            <div class="post-card__actions" aria-label="Post actions">
              <?php if (featureEnabled('recommendations')): ?><button class="post-icon-button post-not-interested" type="button" data-post-id="<?= (int)$post['id'] ?>" aria-label="Not interested in this post" title="Not interested">⋯</button><?php endif; ?>
              <?= renderReportForm('post', (int) $post['id']) ?>
              <form method="post" action="post-actions.php">
                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
                <input type="hidden" name="post_action" value="like">
                <button class="post-icon-button<?= $post['liked'] ? ' is-liked' : '' ?>" type="submit" aria-label="<?= $post['liked'] ? 'Unlike' : 'Like' ?>" title="<?= $post['liked'] ? 'Unlike' : 'Like' ?>">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 8.7c0 5.4-8.8 10.2-8.8 10.2S3.2 14.1 3.2 8.7A4.7 4.7 0 0 1 12 6.1a4.7 4.7 0 0 1 8.8 2.6Z"/></svg><span><?= (int) $post['like_count'] ?></span>
                </button>
              </form>
              <button class="post-icon-button comment-toggle" type="button" aria-controls="comments-<?= (int) $post['id'] ?>" aria-expanded="false" aria-label="View comments" title="View comments">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11.5a7.5 7.5 0 0 1-8 7.5 8.7 8.7 0 0 1-3.2-.6L4 20l1.6-3.7A7.2 7.2 0 0 1 4 11.5 7.5 7.5 0 0 1 12 4a7.5 7.5 0 0 1 8 7.5Z"/></svg><span><?= (int) $post['comment_count'] ?></span>
              </button>
              <button class="post-icon-button share-trigger" type="button" data-share-post-id="<?= (int) $post['id'] ?>" aria-label="Share post" title="Share post">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m21 3-7.2 18-3.4-7.4L3 10.2 21 3Z"/><path d="m10.4 13.6 4.4-4.4"/></svg><span><?= (int) $post['share_count'] ?></span>
              </button>
              <?php if (canDeletePost($post, $user)): ?><?= renderDeletePostForm((int) $post['id'], 'index.php') ?><?php endif; ?>
            </div>
            <div class="post-card__comments" id="comments-<?= (int) $post['id'] ?>" hidden>
              <?php foreach ($comments as $comment): ?>
                <p><strong><?= e($comment['username']) ?></strong>: <?= renderLinkifiedText($comment['content']) ?></p><?= renderReportForm('comment', (int) $comment['id']) ?>
              <?php endforeach; ?>
              <form method="post" action="post-actions.php">
                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
                <input type="hidden" name="post_action" value="comment">
                <label class="field">Add a comment<input name="comment" maxlength="500" required></label>
                <button class="btn" type="submit">Comment</button>
              </form>
            </div>
          </article>
        <?php endforeach; ?>

        <?php if ($posts && count($posts) >= 20): ?><p class="feed-load-more"><a class="btn btn--outline" href="index.php?page=<?= $page + 1 ?>">Load more</a></p><?php elseif ($posts && $page > 1): ?><p class="feed-end" role="status">You’re all caught up.</p><?php endif; ?>

        <dialog class="share-modal" id="share-modal" aria-labelledby="share-modal-title">
          <form method="post" action="share-actions.php" id="share-form">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="post_id" id="share-post-id" value="">
            <header class="share-modal__header"><div><p class="eyebrow">Send privately</p><h2 id="share-modal-title">Share this post</h2></div><button type="button" class="icon-button" data-share-close aria-label="Close share dialog">×</button></header>
            <label class="field">Search people<input type="search" id="share-search" placeholder="Search by username or name" autocomplete="off"></label>
            <div class="share-targets" id="share-targets" aria-live="polite"><p class="share-empty">Loading people…</p></div><p class="share-status" id="share-status" role="status"></p>
            <footer class="share-modal__actions"><button type="button" class="btn btn--outline" data-share-close>Cancel</button><button type="submit" class="btn" id="share-submit" disabled>Share post</button></footer>
          </form>
        </dialog>
        <?php if ($suggestions): ?><aside class="suggestions-card" aria-labelledby="suggestions-title"><h2 id="suggestions-title">Who to follow</h2><?php foreach ($suggestions as $suggestion): ?><article class="suggestion-row"><a href="profile.php?user=<?= rawurlencode($suggestion['username']) ?>"><strong><?= e($suggestion['username']) ?></strong><small><?= (int)$suggestion['mutual_count'] ? 'Followed by people you follow' : ((int)$suggestion['shared_topics'] ? 'Also likes topics you follow' : 'Popular member') ?></small></a><form method="post" action="follow-actions.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="follow"><input type="hidden" name="target_id" value="<?= (int)$suggestion['id'] ?>"><button class="chip" type="submit">Follow</button></form></article><?php endforeach; ?></aside><?php endif; ?>

        <form method="post" action="logout.php" class="logout-form"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><button class="btn btn--outline logout-link" type="submit">Log out</button></form>
      </section>
    </div></main>
  </div>
  <script src="theme.js"></script>
  <script src="post-interactions.js?v=4"></script><script src="genre-editor.js?v=1"></script><script src="index.js?v=2"></script><script src="recommendations.js?v=1"></script><script src="share.js?v=1"></script><script src="view-tracking.js?v=1"></script>
</body>
</html>
