<?php
require_once __DIR__ . '/../backend/app/Models/auth.php';
require_once __DIR__ . '/../backend/app/Models/recommendation.php';
require_once __DIR__ . '/../backend/app/Services/Bm25SearchService.php';
$user = requireLogin();
requireFeature('search');

$term = trim($_GET['q'] ?? '');
$users = [];
$posts = [];

if ($term !== '') {
    $term = mb_substr($term, 0, 100);
    $searchLog = getDB()->prepare('INSERT INTO searches (user_id, query) VALUES (?, ?)');
    $searchLog->execute([$user['id'], $term]);
    updateInterest((int)$user['id'], extractTopics($term), 2);
    $searchTerm = '%' . $term . '%';

    $userQuery = getDB()->prepare(
        'SELECT id, username, bio, avatar
         FROM users
         WHERE status = ? AND role = "user" AND username LIKE ?
         ORDER BY username ASC
         LIMIT 50'
    );
    $userQuery->execute(['active', $searchTerm]);
    $users = $userQuery->fetchAll();

    $postQuery = getDB()->prepare(
        'SELECT p.id, p.user_id, p.content, p.genre, p.created_at, p.media_url, p.media_type, p.media_mime, p.media_alt, p.link_url, p.link_title, p.link_domain, u.username, u.avatar,
            (SELECT COUNT(*) FROM likes l INNER JOIN users like_user ON like_user.id = l.user_id WHERE l.post_id = p.id AND like_user.status = "active") AS like_count,
            (SELECT COUNT(*) FROM comments c INNER JOIN users comment_user ON comment_user.id = c.user_id WHERE c.post_id = p.id AND c.is_removed = 0 AND comment_user.status = "active") AS comment_count,
            (SELECT COUNT(*) FROM shares s INNER JOIN users share_user ON share_user.id = s.user_id WHERE s.post_id = p.id AND share_user.status = "active") AS share_count,
            EXISTS(SELECT 1 FROM likes own_l WHERE own_l.post_id = p.id AND own_l.user_id = ?) AS liked
         FROM posts p
         INNER JOIN users u ON u.id = p.user_id
         WHERE p.is_hidden = 0 AND p.is_removed = 0 AND u.status = ? AND u.role = "user" AND (u.is_private = 0 OR u.id = ? OR EXISTS (SELECT 1 FROM follows vf WHERE vf.follower_id = ? AND vf.following_id = u.id AND vf.status = "accepted")) AND (p.content LIKE ? OR u.username LIKE ?)
         ORDER BY p.created_at DESC'
    );
    $postQuery->execute([$user['id'], 'active', $user['id'], $user['id'], $searchTerm, $searchTerm]);
    $posts = $postQuery->fetchAll();

    $rankedIds = (new \SocialClub\Services\Bm25SearchService(dirname(__DIR__)))->rankPostIds(getDB(), $term);
    if ($rankedIds !== null && $rankedIds !== []) {
        $posts = \SocialClub\Services\Bm25SearchService::orderRows($posts, $rankedIds);
    }
    $posts = array_slice($posts, 0, 50);
}
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&family=Space+Grotesk:wght@700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/tokens.css?v=3">
    <link rel="stylesheet" href="assets/css/base.css?v=3">
    <link rel="stylesheet" href="assets/css/components.css?v=4">
    <link rel="stylesheet" href="assets/css/layout.css?v=4"><link rel="stylesheet" href="assets/css/media-posts.css">
    <link rel="stylesheet" href="assets/css/search.css?v=3">
    <title>Search · The Social Club</title>
</head>
<body>
    <div class="app-shell">
        <?php require __DIR__ . '/../backend/app/Views/partials/nav.php'; ?>
        <main class="app-main">
            <div class="app-main__content">
                <section class="page-panel">
                    <h1 class="page-panel__title">Search</h1>
                    <form class="page-form" method="get" action="search.php">
                        <label class="field">Search<input type="search" name="q" value="<?= e($term) ?>" placeholder="Search people and posts"></label>
                        <button class="btn" type="submit">Search</button>
                    </form>
                </section>

                <?php if ($term !== ''): ?>
                    <section class="feed" aria-live="polite">
                        <h2>People</h2>
                        <?php if ($users): ?>
                            <?php foreach ($users as $resultUser): ?>
                                <a class="search-user-card" href="profile.php?user=<?= rawurlencode($resultUser['username']) ?>">
                                    <article class="post-card">
                                        <header class="post-card__header">
                                            <span class="post-card__author">
                                            <?php if (avatarUrl($resultUser['avatar'] ?? null)): ?>
                                                <span class="post-card__avatar post-card__avatar--image" style="background-image: url('<?= avatarUrl($resultUser['avatar'] ?? null) ?>')" aria-hidden="true"></span>
                                            <?php else: ?>
                                                <span class="post-card__avatar" aria-hidden="true"><?= e(strtoupper(substr($resultUser['username'], 0, 1))) ?></span>
                                            <?php endif; ?>
                                            <strong><?= e($resultUser['username']) ?></strong>
                                            </span>
                                        </header>
                                        <?php if (!empty($resultUser['bio'])): ?><p class="search-user-card__bio"><?= e($resultUser['bio']) ?></p><?php endif; ?>
                                    </article>
                                </a>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="empty-state">No matching usernames.</p>
                        <?php endif; ?>

                        <h2>Posts</h2>
                        <?php if ($posts): ?>
                            <?php foreach ($posts as $post): ?>
                                <?php
                                $commentQuery = getDB()->prepare('SELECT c.id, c.content, u.username FROM comments c INNER JOIN users u ON u.id = c.user_id WHERE c.post_id = ? AND c.is_removed = 0 AND u.status = "active" ORDER BY c.created_at ASC');
                                $commentQuery->execute([$post['id']]);
                                $comments = $commentQuery->fetchAll();
                                ?>
                                <article class="post-card" id="post-<?= (int) $post['id'] ?>">
                                    <header class="post-card__header">
                                        <a class="post-card__author-link" href="profile.php?user=<?= rawurlencode($post['username']) ?>">
                                            <?php if (avatarUrl($post['avatar'] ?? null)): ?>
                                                <span class="post-card__avatar post-card__avatar--image" style="background-image: url('<?= avatarUrl($post['avatar'] ?? null) ?>')" aria-hidden="true"></span>
                                            <?php else: ?>
                                                <span class="post-card__avatar" aria-hidden="true"><?= e(strtoupper(substr($post['username'], 0, 1))) ?></span>
                                            <?php endif; ?>
                                            <strong><?= e($post['username']) ?></strong>
                                        </a>
                                        <time datetime="<?= e($post['created_at']) ?>"><?= e($post['created_at']) ?></time>
                                    </header>
                                    <div class="post-card__content-link"><?php if (normalizeGenre($post['genre'] ?? 'general') !== 'general'): ?><span class="post-card__genre"><?= e(genreLabel($post['genre'] ?? 'general')) ?></span><?php endif; ?><p class="post-card__content"><?= renderLinkifiedText($post['content']) ?></p></div>
                                    <?= renderPostMedia($post) ?>
                                    <div class="post-card__actions">
                                        <?= renderReportForm('post', (int) $post['id'], 'search.php?q=' . rawurlencode($term)) ?>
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
                                        <?php if (canDeletePost($post, $user)): ?><?= renderDeletePostForm((int) $post['id'], 'search.php?q=' . rawurlencode($term)) ?><?php endif; ?>
                                    </div>
                                    <div class="post-card__comments" id="comments-<?= (int) $post['id'] ?>" hidden>
                                        <?php foreach ($comments as $comment): ?><p><strong><?= e($comment['username']) ?></strong>: <?= renderLinkifiedText($comment['content']) ?></p><?= renderReportForm('comment', (int) $comment['id'], 'search.php?q=' . rawurlencode($term)) ?><?php endforeach; ?>
                                        <form method="post" action="post-actions.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>"><input type="hidden" name="post_action" value="comment"><label class="field">Add a comment<input name="comment" maxlength="500" required></label><button class="btn" type="submit">Comment</button></form>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="empty-state">No matching posts.</p>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </div>
        </main>
    </div>
    <script src="theme.js"></script><script src="post-interactions.js?v=4"></script><script src="share.js?v=1"></script>
</body>
</html>
