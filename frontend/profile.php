<?php
require_once __DIR__ . '/../includes/auth.php';
$user = requireLogin();

$postQuery = getDB()->prepare(
    'SELECT p.id, p.content, p.created_at,
        (SELECT COUNT(*) FROM likes l WHERE l.post_id = p.id) AS like_count,
        (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comment_count,
        (SELECT COUNT(*) FROM shares s WHERE s.post_id = p.id) AS share_count
     FROM posts p
     WHERE p.user_id = ? AND p.is_hidden = 0
     ORDER BY p.created_at DESC'
);
$postQuery->execute([$user['id']]);
$profilePosts = $postQuery->fetchAll();
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&family=Space+Grotesk:wght@700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/tokens.css">
    <link rel="stylesheet" href="assets/css/base.css">
    <link rel="stylesheet" href="assets/css/components.css">
    <link rel="stylesheet" href="assets/css/layout.css">
    <title>Profile Â· The Social Club</title>
</head>
<body>
    <div class="app-shell">
        <?php require __DIR__ . '/../includes/nav.php'; ?>
        <main class="app-main">
            <div class="app-main__content">
                <section class="profile-panel" aria-labelledby="page-title">
                    <div class="profile-actions">
                        <a class="btn btn--outline" href="settings.php">Settings</a>
                        <a class="btn" href="edit-profile.php">Edit profile</a>
                    </div>
                    <h1 class="page-panel__title" id="page-title">Profile</h1>
                    <?php if (!empty($user['avatar'])): ?>
                        <div class="profile-avatar profile-avatar--image" id="profile-avatar" aria-label="Profile picture" style="background-image: url('../<?= e($user['avatar']) ?>')"></div>
                    <?php else: ?>
                        <div class="profile-avatar" id="profile-avatar" aria-label="Profile picture">?</div>
                    <?php endif; ?>
                    <p class="profile-handle" id="profile-user"><?= e($user['username']) ?></p>
                    <p class="page-panel__text" id="profile-bio"><?= e($user['bio'] ?? '') ?></p>
                    <div class="profile-stats" aria-label="Profile statistics">
                        <span><strong id="post-count"><?= count($profilePosts) ?></strong> posts</span>
                        <button class="profile-stat" id="followers-button" type="button"><strong id="follower-count">0</strong> followers</button>
                        <button class="profile-stat" id="following-button" type="button"><strong id="following-count">0</strong> following</button>
                    </div>
                </section>
                <section class="feed" aria-labelledby="my-posts-title">
                    <h2 id="my-posts-title">My posts</h2>
                    <?php if (!$profilePosts): ?>
                        <p class="empty-state">You have not posted anything yet.</p>
                    <?php else: ?>
                        <?php foreach ($profilePosts as $post): ?>
                            <article class="post-card" id="post-<?= (int) $post['id'] ?>">
                                <header class="post-card__header">
                                    <div class="post-card__author">
                                        <?php if (!empty($user['avatar'])): ?>
                                            <span class="post-card__avatar post-card__avatar--image" style="background-image: url('../<?= e($user['avatar']) ?>')" aria-hidden="true"></span>
                                        <?php else: ?>
                                            <span class="post-card__avatar" aria-hidden="true"><?= e(strtoupper(substr($user['username'], 0, 1))) ?></span>
                                        <?php endif; ?>
                                        <strong><?= e($user['username']) ?></strong>
                                    </div>
                                    <time datetime="<?= e($post['created_at']) ?>"><?= e($post['created_at']) ?></time>
                                </header>
                                <p class="post-card__content"><?= nl2br(e($post['content'])) ?></p>
                                <p class="post-card__stats">Likes: <?= (int) $post['like_count'] ?> · Comments: <?= (int) $post['comment_count'] ?> · Shares: <?= (int) $post['share_count'] ?></p>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </section>
            </div>
        </main>
    </div>
    <div class="profile-modal" id="profile-modal" hidden>
        <div class="profile-modal__backdrop" data-modal-close></div>
        <section class="profile-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="profile-modal-title">
            <div class="profile-modal__header">
                <h2 id="profile-modal-title">Followers</h2>
                <button class="profile-modal__close" type="button" aria-label="Close" data-modal-close>Ã—</button>
            </div>
            <p class="profile-modal__status" id="profile-modal-status"></p>
            <ul class="profile-modal__list" id="profile-modal-list"></ul>
        </section>
    </div>
    <script src="theme.js"></script>
    <script src="profile.js"></script>
</body>
</html>
