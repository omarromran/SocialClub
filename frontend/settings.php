<?php
require_once __DIR__ . '/../backend/app/Models/auth.php';
require_once __DIR__ . '/../backend/app/Models/recommendation.php';

$user = currentUser();
if (!$user) redirect('login.php');
$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'privacy') {
    if (!verifyCsrf($_POST['csrf'] ?? null)) jsonResponse(['error' => 'Invalid request.'], 403);
    $private = filter_var($_POST['is_private'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1]]);
    if ($private === false) jsonResponse(['error' => 'Invalid privacy setting.'], 422);
    try {
        $db->beginTransaction();
        $db->prepare('UPDATE users SET is_private = ? WHERE id = ?')->execute([$private, $user['id']]);
        if (!$private) {
            $db->prepare('UPDATE follows SET status = "accepted" WHERE following_id = ? AND status = "pending"')->execute([$user['id']]);
            $db->prepare('DELETE FROM notifications WHERE user_id = ? AND type = "follow_request"')->execute([$user['id']]);
        }
        $db->commit();
        jsonResponse(['ok' => true, 'is_private' => (bool) $private]);
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        jsonResponse(['error' => 'Unable to update privacy settings.'], 500);
    }
}

$likedQuery = $db->prepare('SELECT p.id, p.content, p.genre, p.created_at, u.username, l.created_at AS interaction_at FROM likes l INNER JOIN posts p ON p.id = l.post_id INNER JOIN users u ON u.id = p.user_id WHERE l.user_id = ? AND p.is_removed = 0 ORDER BY l.created_at DESC LIMIT 12');
$likedQuery->execute([$user['id']]);
$likedPosts = $likedQuery->fetchAll();

$commentedQuery = $db->prepare('SELECT p.id, p.content, p.genre, p.created_at, u.username, c.content AS interaction_content, c.created_at AS interaction_at FROM comments c INNER JOIN posts p ON p.id = c.post_id INNER JOIN users u ON u.id = p.user_id WHERE c.user_id = ? AND c.is_removed = 0 AND p.is_removed = 0 ORDER BY c.created_at DESC LIMIT 12');
$commentedQuery->execute([$user['id']]);
$commentedPosts = $commentedQuery->fetchAll();

$sharedQuery = $db->prepare('SELECT p.id, p.content, p.genre, p.created_at, u.username, s.created_at AS interaction_at FROM shares s INNER JOIN posts p ON p.id = s.post_id INNER JOIN users u ON u.id = p.user_id WHERE s.user_id = ? AND p.is_removed = 0 ORDER BY s.created_at DESC LIMIT 12');
$sharedQuery->execute([$user['id']]);
$sharedPosts = $sharedQuery->fetchAll();

function settingsIcon(string $name): string
{
    $paths = [
        'account' => '<circle cx="12" cy="8" r="3"/><path d="M5 20a7 7 0 0 1 14 0"/>',
        'privacy' => '<path d="M12 3 20 6v5c0 5-3.5 8.5-8 10-4.5-1.5-8-5-8-10V6z"/><path d="m9 12 2 2 4-4"/>',
        'security' => '<rect x="5" y="10" width="14" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
        'activity' => '<path d="M3 12h4l2-6 4 12 2-6h6"/>',
        'appearance' => '<circle cx="12" cy="12" r="8"/><path d="M12 4v16M4 12h16"/>',
        'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 4.4 1.6c-1.2 1-1.9 1.4-1.9 3M12 17h.01"/>',
        'danger' => '<path d="m12 4 8 15H4z"/><path d="M12 9v4M12 16h.01"/>',
        'logout' => '<path d="M10 5H5v14h5M14 8l4 4-4 4M18 12H9"/>',
    ];
    return '<svg viewBox="0 0 24 24" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="assets/css/tokens.css?v=5"><link rel="stylesheet" href="assets/css/base.css?v=5"><link rel="stylesheet" href="assets/css/components.css?v=5"><link rel="stylesheet" href="assets/css/layout.css?v=6"><link rel="stylesheet" href="assets/css/settings.css?v=3">
    <title>Settings · The Social Club</title>
</head>
<body>
    <div class="settings-shell">
        <aside class="settings-aside">
            <a class="app-brand settings-brand" href="<?= $user['role'] === 'admin' ? 'admin.php' : 'index.php' ?>">The Social Club</a>
            <div class="settings-nav" aria-label="Settings sections">
                <div class="settings-nav__intro">
                    <a class="settings-back" href="<?= $user['role'] === 'admin' ? 'admin.php' : 'profile.php' ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/><path d="M9 12h10"/></svg><span><?= $user['role'] === 'admin' ? 'Back to admin' : 'Back to profile' ?></span></a>
                    <p class="eyebrow">Account</p><h1>Settings</h1><p>Manage your account and experience.</p>
                </div>
                <nav>
                    <a href="#account"><span><?= settingsIcon('account') ?></span> Your account</a>
                    <a href="#privacy"><span><?= settingsIcon('privacy') ?></span> Account privacy</a>
                    <a href="#security"><span><?= settingsIcon('security') ?></span> Security</a>
                    <a href="#interactions"><span><?= settingsIcon('activity') ?></span> Your interactions</a>
                    <a href="#appearance"><span><?= settingsIcon('appearance') ?></span> Appearance</a>
                    <a href="#help"><span><?= settingsIcon('help') ?></span> Help &amp; feedback</a>
                    <a href="#actions"><span><?= settingsIcon('danger') ?></span> Account actions</a>
                </nav>
            </div>
        </aside>
        <main class="app-main app-main--settings">
            <div class="app-main__content settings-page">
                <div class="settings-layout">
                    <div class="settings-content">
                        <header class="settings-page-header"><div><p class="eyebrow">Account preferences</p><h2 id="settings-title">Settings</h2><p>Control your profile, privacy, security, and activity in one place.</p></div><a class="btn btn--outline settings-header-action" href="<?= $user['role'] === 'admin' ? 'admin.php' : 'profile.php' ?>"><?= $user['role'] === 'admin' ? 'Back to admin' : 'View profile' ?></a></header>

                        <section class="settings-section settings-section--account" id="account" aria-labelledby="account-title">
                            <div class="settings-section__heading"><div><p class="settings-section__kicker">Profile</p><h2 id="account-title">Your account</h2><p>Review your account information and profile details.</p></div><a class="settings-text-link" href="edit-profile.php">Edit profile</a></div>
                            <div class="settings-account-card"><div class="settings-account-avatar"><?= e(strtoupper(substr((string) $user['username'], 0, 1))) ?></div><div class="settings-account-copy"><strong>@<?= e($user['username']) ?></strong><span><?= e($user['email']) ?></span><small>Member since <?= e(date('M Y', strtotime((string) $user['created_at']))) ?></small></div><span class="settings-status-badge">Active</span></div>
                        </section>

                        <section class="settings-section" id="privacy" aria-labelledby="privacy-title">
                            <div class="settings-section__heading"><div><p class="settings-section__kicker">Visibility</p><h2 id="privacy-title">Account privacy</h2><p>Choose who can follow you and see your posts.</p></div></div>
                            <label class="settings-switch-row" for="private-account"><span><strong>Private account</strong><small>Only people you approve can follow you and see your posts.</small></span><input class="settings-switch" id="private-account" type="checkbox" aria-describedby="privacy-status" <?= !empty($user['is_private']) ? 'checked' : '' ?> data-csrf="<?= e(csrfToken()) ?>"></label>
                            <p class="settings-status" id="privacy-status" role="status" aria-live="polite"></p>
                        </section>

                        <section class="settings-section" id="security" aria-labelledby="security-title">
                            <div class="settings-section__heading"><div><p class="settings-section__kicker">Protection</p><h2 id="security-title">Security</h2><p>Keep your password private and up to date.</p></div></div>
                            <form class="settings-form settings-form--security" id="password-form" data-csrf="<?= e(csrfToken()) ?>" action="settings-actions.php" method="post">
                                <label class="field">Current password<input name="currentPassword" type="password" autocomplete="current-password" required></label>
                                <label class="field">New password<span class="settings-password-field"><input name="newPassword" type="password" autocomplete="new-password" minlength="8" required><button type="button" class="password-toggle" data-target="newPassword" aria-pressed="false">Show</button></span></label>
                                <label class="field">Confirm new password<input name="confirmPassword" type="password" autocomplete="new-password" minlength="8" required></label>
                                <div class="settings-form__footer"><button class="btn settings-action" type="submit">Update password</button><p class="settings-status" id="password-status" role="status" aria-live="polite"></p></div>
                            </form>
                        </section>

                        <section class="settings-section" id="interactions" aria-labelledby="interactions-title">
                            <div class="settings-section__heading"><div><p class="settings-section__kicker">Your activity</p><h2 id="interactions-title">Your interactions</h2><p>Posts you have liked, commented on, or shared.</p></div></div>
                            <div class="settings-history-grid">
                                <section class="settings-history" aria-labelledby="liked-title"><h3 id="liked-title">Liked posts</h3><?php foreach ($likedPosts as $post): ?><a class="settings-history-item" href="post.php?id=<?= (int) $post['id'] ?>"><span class="settings-history-icon"><?= settingsIcon('activity') ?></span><span><strong>@<?= e($post['username']) ?></strong><?php if (normalizeGenre($post['genre'] ?? 'general') !== 'general'): ?><small><?= e(genreLabel($post['genre'])) ?> · <?= e(date('M j, Y', strtotime($post['interaction_at']))) ?></small><?php else: ?><small><?= e(date('M j, Y', strtotime($post['interaction_at']))) ?></small><?php endif; ?><em><?= e(mb_strimwidth((string) ($post['content'] ?: '[Media post]'), 0, 88, '…')) ?></em></span></a><?php endforeach; ?><?php if (!$likedPosts): ?><p class="settings-empty">No liked posts yet.</p><?php endif; ?></section>
                                <section class="settings-history" aria-labelledby="commented-title"><h3 id="commented-title">Comments</h3><?php foreach ($commentedPosts as $post): ?><a class="settings-history-item" href="post.php?id=<?= (int) $post['id'] ?>"><span class="settings-history-icon settings-history-icon--comment"><?= settingsIcon('help') ?></span><span><strong>@<?= e($post['username']) ?></strong><small><?= e(date('M j, Y', strtotime($post['interaction_at']))) ?></small><em><?= e(mb_strimwidth((string) $post['interaction_content'], 0, 88, '…')) ?></em></span></a><?php endforeach; ?><?php if (!$commentedPosts): ?><p class="settings-empty">No comments yet.</p><?php endif; ?></section>
                                <section class="settings-history" aria-labelledby="shared-title"><h3 id="shared-title">Shared posts</h3><?php foreach ($sharedPosts as $post): ?><a class="settings-history-item" href="post.php?id=<?= (int) $post['id'] ?>"><span class="settings-history-icon settings-history-icon--share"><?= settingsIcon('activity') ?></span><span><strong>@<?= e($post['username']) ?></strong><small><?= e(date('M j, Y', strtotime($post['interaction_at']))) ?></small><em><?= e(mb_strimwidth((string) ($post['content'] ?: '[Media post]'), 0, 88, '…')) ?></em></span></a><?php endforeach; ?><?php if (!$sharedPosts): ?><p class="settings-empty">No shared posts yet.</p><?php endif; ?></section>
                            </div>
                        </section>

                        <section class="settings-section" id="appearance" aria-labelledby="appearance-title">
                            <div class="settings-section__heading"><div><p class="settings-section__kicker">Interface</p><h2 id="appearance-title">Appearance</h2><p>Choose how The Social Club looks on this device.</p></div></div>
                            <div class="settings-theme-picker" id="theme-picker" role="radiogroup" aria-label="Choose light or dark appearance"><button class="theme-option" type="button" role="radio" aria-checked="false" data-theme-choice="light"><span class="theme-swatch theme-swatch--light" aria-hidden="true"></span><strong>Light</strong><small>Bright and clear</small></button><button class="theme-option" type="button" role="radio" aria-checked="false" data-theme-choice="dark"><span class="theme-swatch theme-swatch--dark" aria-hidden="true"></span><strong>Dark</strong><small>Low-light comfort</small></button></div>
                        </section>

                        <section class="settings-section" id="help" aria-labelledby="feedback-title">
                            <div class="settings-section__heading"><div><p class="settings-section__kicker">Support</p><h2 id="feedback-title">Help &amp; feedback</h2><p>Tell us what is working or what we can improve.</p></div></div>
                            <form class="settings-form" id="feedback-form" data-csrf="<?= e(csrfToken()) ?>" action="settings-actions.php" method="post"><label class="field">Category<select name="category"><option value="bug">Bug</option><option value="suggestion">Suggestion</option><option value="account">Account</option><option value="other">Other</option></select></label><label class="field" for="feedback-message">Message<textarea id="feedback-message" name="message" maxlength="2000" rows="5" placeholder="Share your thoughts with us…" required></textarea></label><div class="settings-form__footer"><button class="btn settings-action" type="submit">Send feedback</button><p class="settings-status" id="feedback-status" role="status" aria-live="polite"></p></div></form>
                        </section>

                        <section class="settings-section settings-account-actions" id="actions" aria-labelledby="account-actions-title">
                            <div class="settings-section__heading"><div><p class="settings-section__kicker">Account</p><h2 id="account-actions-title">Account actions</h2><p>Sign out of this device or permanently remove your account.</p></div></div>
                            <div class="settings-logout-row"><div><strong>Log out</strong><small>End your current session on this device.</small></div><form method="post" action="logout.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><button class="btn btn--outline settings-action" type="submit">Log out</button></form></div>
                            <div class="settings-danger-zone"><div><p class="settings-section__kicker">Danger zone</p><h3>Delete account</h3><p>This permanently removes your profile, posts, messages, and associated data.</p></div><form class="settings-form" id="delete-account-form" data-csrf="<?= e(csrfToken()) ?>" action="settings-actions.php" method="post"><label class="field" for="delete-password">Current password<input id="delete-password" name="password" type="password" autocomplete="current-password" required></label><label class="field" for="delete-confirmation">Type DELETE to confirm<input id="delete-confirmation" name="confirmation" required></label><button class="btn settings-action btn--danger" type="submit" disabled>Delete account</button><p class="settings-status" id="delete-status" role="status" aria-live="polite"></p></form></div>
                        </section>
                    </div>
                </div>
            </div>
        </main>
    </div>
    <script src="theme.js"></script><script src="validation.js"></script><script src="settings.js?v=3"></script>
</body>
</html>
