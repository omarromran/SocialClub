<?php
require_once __DIR__ . '/../backend/app/Models/auth.php';
require_once __DIR__ . '/../backend/app/Models/recommendation.php';
$user = requireLogin();

$requestedUsername = trim($_GET['user'] ?? $user['username']);
$profileQuery = getDB()->prepare('SELECT * FROM users WHERE username = ? AND status = ? AND role = "user" LIMIT 1');
$profileQuery->execute([$requestedUsername, 'active']);
$profileUser = $profileQuery->fetch();

if (!$profileUser) {
    http_response_code(404);
    exit('Profile not found.');
}

$isOwnProfile = (int) $profileUser['id'] === (int) $user['id'];
$canViewProfile = canViewUserContent((int) $user['id'], (int) $profileUser['id']);
$followState = getFollowState((int) $user['id'], (int) $profileUser['id']);
$followerQuery = getDB()->prepare('SELECT COUNT(*) FROM follows f INNER JOIN users u ON u.id=f.follower_id WHERE f.following_id = ? AND f.status = ? AND u.status = "active"');
$followerQuery->execute([$profileUser['id'], 'accepted']);
$followerCount = (int) $followerQuery->fetchColumn();
$followingQuery = getDB()->prepare('SELECT COUNT(*) FROM follows f INNER JOIN users u ON u.id=f.following_id WHERE f.follower_id = ? AND f.status = ? AND u.status = "active"');
$followingQuery->execute([$profileUser['id'], 'accepted']);
$followingCount = (int) $followingQuery->fetchColumn();

$isFollowing = false;
if (!$isOwnProfile) {
    $followQuery = getDB()->prepare('SELECT status FROM follows WHERE follower_id = ? AND following_id = ? LIMIT 1');
    $followQuery->execute([$user['id'], $profileUser['id']]);
    $isFollowing = $followQuery->fetchColumn() === 'accepted';
}

$postQuery = getDB()->prepare(
    'SELECT p.id, p.user_id, p.content, p.genre, p.created_at, p.media_url, p.media_type, p.media_mime, p.media_alt, p.link_url, p.link_title, p.link_domain,
        (SELECT COUNT(*) FROM likes l INNER JOIN users like_user ON like_user.id = l.user_id WHERE l.post_id = p.id AND like_user.status = "active") AS like_count,
        (SELECT COUNT(*) FROM comments c INNER JOIN users comment_user ON comment_user.id = c.user_id WHERE c.post_id = p.id AND c.is_removed = 0 AND comment_user.status = "active") AS comment_count,
        (SELECT COUNT(*) FROM shares s INNER JOIN users share_user ON share_user.id = s.user_id WHERE s.post_id = p.id AND share_user.status = "active") AS share_count,
        EXISTS(SELECT 1 FROM likes own_l WHERE own_l.post_id = p.id AND own_l.user_id = ?) AS liked
     FROM posts p
     WHERE p.user_id = ? AND p.is_hidden = 0 AND p.is_removed = 0 AND EXISTS (SELECT 1 FROM users active_user WHERE active_user.id = p.user_id AND active_user.status = "active" AND active_user.role = "user")
     ORDER BY p.created_at DESC'
);
$postQuery->execute([$user['id'], $profileUser['id']]);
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
    <link rel="stylesheet" href="assets/css/tokens.css?v=3">
    <link rel="stylesheet" href="assets/css/base.css?v=3">
    <link rel="stylesheet" href="assets/css/components.css?v=4">
    <link rel="stylesheet" href="assets/css/layout.css?v=4"><link rel="stylesheet" href="assets/css/media-posts.css">
    <link rel="stylesheet" href="assets/css/profile.css?v=3">
    <title>Profile · The Social Club</title>
</head>
<body>
    <div class="app-shell">
        <?php require __DIR__ . '/../backend/app/Views/partials/nav.php'; ?>
        <main class="app-main">
            <div class="app-main__content">
                <section class="profile-panel" aria-labelledby="page-title">
                    <div class="profile-actions">
                        <?php if ($isOwnProfile): ?>
                            <a class="btn btn--outline" href="settings.php">Settings</a>
                            <a class="btn" href="edit-profile.php">Edit profile</a>
                        <?php else: ?>
                            <?php if (featureEnabled('messaging')): ?>
                                <a class="btn btn--outline" href="messages.php?with=<?= rawurlencode($profileUser['username']) ?>">Message</a>
                            <?php endif; ?>
                            <?php if (featureEnabled('follow')): ?>
                            <form method="post" action="follow-actions.php">
                                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                <input type="hidden" name="target_id" value="<?= (int) $profileUser['id'] ?>">
                                <input type="hidden" name="action" value="<?= $followState === 'following' ? 'unfollow' : ($followState === 'pending' ? 'cancel_request' : 'follow') ?>">
                                <button class="btn" type="submit"><?= $followState === 'following' ? 'Following' : ($followState === 'pending' ? 'Requested' : 'Follow') ?></button>
                            </form>
                        <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <h1 class="page-panel__title" id="page-title">Profile</h1>
                    <?php if (avatarUrl($profileUser['avatar'] ?? null)): ?>
                        <div class="profile-avatar profile-avatar--image" id="profile-avatar" aria-label="Profile picture" style="background-image: url('<?= avatarUrl($profileUser['avatar'] ?? null) ?>')"></div>
                    <?php else: ?>
                        <div class="profile-avatar" id="profile-avatar" aria-label="Profile picture"><?= e(strtoupper(substr($profileUser['username'], 0, 1))) ?></div>
                    <?php endif; ?>
                    <p class="profile-handle" id="profile-user"><?= e($profileUser['username']) ?></p>
                    <p class="page-panel__text" id="profile-bio"><?= e($profileUser['bio'] ?? '') ?></p>
                    <div class="profile-stats" aria-label="Profile statistics">
                        <span><strong id="post-count"><?= count($profilePosts) ?></strong> posts</span>
                        <button class="profile-stat" id="followers-button" type="button"><strong id="follower-count"><?= $followerCount ?></strong> followers</button>
                        <button class="profile-stat" id="following-button" type="button"><strong id="following-count"><?= $followingCount ?></strong> following</button>
                    </div>
                    <?php if (!$canViewProfile && !$isOwnProfile): ?><div class="empty-state private-account-notice"><strong>This account is private</strong><p>Follow this account to see its posts.</p></div><?php endif; ?>
                </section>
                <?php if ($canViewProfile || $isOwnProfile): ?>
                <section class="feed profile-posts" aria-labelledby="my-posts-title">
                    <h2 id="my-posts-title"><?= $isOwnProfile ? 'My posts' : e($profileUser['username']) . '’s posts' ?></h2>
                    <?php if (!$profilePosts): ?>
                        <p class="empty-state">This user has not posted anything yet.</p>
                    <?php else: ?>
                        <?php foreach ($profilePosts as $post): ?>
                            <?php
                            $commentQuery = getDB()->prepare('SELECT c.id, c.content, u.username FROM comments c INNER JOIN users u ON u.id = c.user_id WHERE c.post_id = ? AND c.is_removed = 0 AND u.status = "active" ORDER BY c.created_at ASC');
                            $commentQuery->execute([$post['id']]);
                            $comments = $commentQuery->fetchAll();
                            ?>
                            <article class="post-card" id="post-<?= (int) $post['id'] ?>">
                                <header class="post-card__header">
                                    <a class="post-card__author-link" href="profile.php?user=<?= rawurlencode($profileUser['username']) ?>">
                                        <?php if (avatarUrl($profileUser['avatar'] ?? null)): ?>
                                            <span class="post-card__avatar post-card__avatar--image" style="background-image: url('<?= avatarUrl($profileUser['avatar'] ?? null) ?>')" aria-hidden="true"></span>
                                        <?php else: ?>
                                            <span class="post-card__avatar" aria-hidden="true"><?= e(strtoupper(substr($profileUser['username'], 0, 1))) ?></span>
                                        <?php endif; ?>
                                        <strong><?= e($profileUser['username']) ?></strong>
                                    </a>
                                    <time datetime="<?= e($post['created_at']) ?>"><?= e($post['created_at']) ?></time>
                                </header>
                                <div class="post-card__content-link"><?= renderGenreControl($post, $user, 'profile.php' . ($isOwnProfile ? '' : '?user=' . rawurlencode($profileUser['username']))) ?><p class="post-card__content"><?= renderLinkifiedText($post['content']) ?></p></div>
                                <?= renderPostMedia($post) ?>
                                <div class="post-card__actions">
                                    <?= renderReportForm('post', (int) $post['id'], 'profile.php?user=' . rawurlencode($profileUser['username'])) ?>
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
                                    <?php if (canDeletePost($post, $user)): ?><?= renderDeletePostForm((int) $post['id'], $isOwnProfile ? 'profile.php' : 'profile.php?user=' . rawurlencode($profileUser['username'])) ?><?php endif; ?>
                                </div>
                                <div class="post-card__comments" id="comments-<?= (int) $post['id'] ?>" hidden>
                                    <?php foreach ($comments as $comment): ?><p><strong><?= e($comment['username']) ?></strong>: <?= renderLinkifiedText($comment['content']) ?></p><?= renderReportForm('comment', (int) $comment['id']) ?><?php endforeach; ?>
                                    <form method="post" action="post-actions.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>"><input type="hidden" name="post_action" value="comment"><label class="field">Add a comment<input name="comment" maxlength="500" required></label><button class="btn" type="submit">Comment</button></form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </section>
                <?php endif; ?>
            </div>
        </main>
    </div>
    <div class="profile-modal" id="profile-modal" hidden data-user-id="<?= (int) $profileUser['id'] ?>" data-own-profile="<?= $isOwnProfile ? '1' : '0' ?>" data-csrf="<?= e(csrfToken()) ?>">
        <div class="profile-modal__backdrop" data-modal-close></div>
        <section class="profile-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="profile-modal-title">
            <div class="profile-modal__header">
                <h2 id="profile-modal-title">Followers</h2>
                <button class="profile-modal__close" type="button" aria-label="Close" data-modal-close>×</button>
            </div>
            <p class="profile-modal__status" id="profile-modal-status"></p>
            <ul class="profile-modal__list" id="profile-modal-list"></ul>
        </section>
    </div>
    <script src="theme.js"></script><script src="post-interactions.js?v=4"></script><script src="share.js?v=1"></script><script src="genre-editor.js?v=1"></script><script src="profile.js"></script>
</body>
</html>
