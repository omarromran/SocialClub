<?php
require_once __DIR__ . '/../includes/auth.php';
$user = requireLogin();

$term = trim($_GET['q'] ?? '');
$users = [];
$posts = [];

if ($term !== '') {
    $searchTerm = '%' . $term . '%';

    $userQuery = getDB()->prepare(
        'SELECT id, username, bio
         FROM users
         WHERE status = ? AND username LIKE ?
         ORDER BY username ASC
         LIMIT 50'
    );
    $userQuery->execute(['active', $searchTerm]);
    $users = $userQuery->fetchAll();

    $postQuery = getDB()->prepare(
        'SELECT p.id, p.content, p.created_at, u.username
         FROM posts p
         INNER JOIN users u ON u.id = p.user_id
         WHERE p.is_hidden = 0 AND u.status = ? AND (p.content LIKE ? OR u.username LIKE ?)
         ORDER BY p.created_at DESC
         LIMIT 50'
    );
    $postQuery->execute(['active', $searchTerm, $searchTerm]);
    $posts = $postQuery->fetchAll();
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
    <link rel="stylesheet" href="assets/css/tokens.css">
    <link rel="stylesheet" href="assets/css/base.css">
    <link rel="stylesheet" href="assets/css/components.css">
    <link rel="stylesheet" href="assets/css/layout.css">
    <title>Search · The Social Club</title>
</head>
<body>
    <div class="app-shell">
        <?php require __DIR__ . '/../includes/nav.php'; ?>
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
                                <article class="post-card">
                                    <div class="post-card__header"><a href="profile.php?user=<?= rawurlencode($resultUser['username']) ?>"><strong><?= e($resultUser['username']) ?></strong></a></div>
                                    <?php if ($resultUser['bio']): ?><p class="post-card__content"><?= e($resultUser['bio']) ?></p><?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="empty-state">No matching usernames.</p>
                        <?php endif; ?>

                        <h2>Posts</h2>
                        <?php if ($posts): ?>
                            <?php foreach ($posts as $post): ?>
                                <article class="post-card" id="post-<?= (int) $post['id'] ?>">
                                    <header class="post-card__header">
                                        <strong><?= e($post['username']) ?></strong>
                                        <time datetime="<?= e($post['created_at']) ?>"><?= e($post['created_at']) ?></time>
                                    </header>
                                    <p class="post-card__content"><?= nl2br(e($post['content'])) ?></p>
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
    <script src="theme.js"></script>
</body>
</html>
