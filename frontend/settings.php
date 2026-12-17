<?php
require_once __DIR__ . '/../includes/auth.php';
$user = requireLogin();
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
        $db->commit(); jsonResponse(['ok' => true, 'is_private' => (bool) $private]);
    } catch (Throwable $error) { if ($db->inTransaction()) $db->rollBack(); jsonResponse(['error' => 'Unable to update privacy settings.'], 500); }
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
    <title>Settings · The Social Club</title>
</head>
<body>
    <div class="app-shell">
        <?php require __DIR__ . '/../includes/nav.php'; ?>
        <main class="app-main">
            <div class="app-main__content">
                <section class="settings-panel" aria-labelledby="settings-title">
                    <header class="settings-header">
                        <h1 class="page-panel__title" id="settings-title">Settings</h1>
                        <p class="settings-intro">Manage your privacy, security, and how The Social Club looks.</p>
                    </header>

                    <section class="settings-section" aria-labelledby="privacy-title">
                        <div>
                            <h2 id="privacy-title">Privacy and security</h2>
                            <p class="settings-help">Choose who can see your account and update your password.</p>
                        </div>
                        <label class="settings-switch-row" for="private-account">
                            <span><strong>Private account</strong><span class="settings-help">Only people you approve can follow you and see your posts.</span></span>
                            <input class="settings-switch" id="private-account" type="checkbox" aria-describedby="privacy-status" <?= !empty($user['is_private']) ? 'checked' : '' ?> data-csrf="<?= e(csrfToken()) ?>">
                        </label>
                        <p class="settings-status" id="privacy-status" role="status" aria-live="polite"></p>

                        <form class="settings-form" id="password-form" data-csrf="<?= e(csrfToken()) ?>" action="settings-actions.php" method="post">
                            <h3>Change password</h3>
                            <label class="field">Current password<input name="currentPassword" type="password" autocomplete="current-password" required></label>
                            <label class="field">New password<input name="newPassword" type="password" autocomplete="new-password" minlength="8" required><button type="button" class="chip password-toggle" data-target="newPassword">Show</button></label>
                            <label class="field">Confirm new password<input name="confirmPassword" type="password" autocomplete="new-password" minlength="8" required></label>
                            <button class="btn settings-action" type="submit">Update password</button>
                            <p class="settings-status" id="password-status" role="status" aria-live="polite"></p>
                        </form>
                    </section>

                    <section class="settings-section" aria-labelledby="appearance-title">
                        <div>
                            <h2 id="appearance-title">Appearance</h2>
                            <p class="settings-help">Choose a theme for the whole website.</p>
                        </div>
                        <div class="theme-picker" id="theme-picker" role="radiogroup" aria-label="Choose a theme">
                            
                            <button class="theme-option" type="button" role="radio" aria-checked="false" data-theme-choice="sleek-dark"><span class="theme-swatch theme-swatch--sleek-dark" aria-hidden="true"></span><span>Midnight Ash</span></button>
                            <button class="theme-option" type="button" role="radio" aria-checked="false" data-theme-choice="tech-saas"><span class="theme-swatch theme-swatch--tech-saas" aria-hidden="true"></span><span>Pure Ivory</span></button>
                            <button class="theme-option" type="button" role="radio" aria-checked="false" data-theme-choice="ocean"><span class="theme-swatch theme-swatch--ocean" aria-hidden="true"></span><span>Deep Abyss</span></button>
                            <button class="theme-option" type="button" role="radio" aria-checked="false" data-theme-choice="mocha-gold"><span class="theme-swatch theme-swatch--mocha-gold" aria-hidden="true"></span><span>Espresso Luxe</span></button>
                            <button class="theme-option" type="button" role="radio" aria-checked="false" data-theme-choice="forest-crimson"><span class="theme-swatch theme-swatch--forest-crimson" aria-hidden="true"></span><span>Ember Woods</span></button>
                        </div>
                    </section>

                    <section class="settings-section" aria-labelledby="feedback-title">
                        <div>
                            <h2 id="feedback-title">Help and feedback</h2>
                            <p class="settings-help">We hear you. Tell us what’s working or what we could improve.</p>
                        </div>
                        <form class="settings-form" id="feedback-form" data-csrf="<?= e(csrfToken()) ?>" action="settings-actions.php" method="post">
                            <label class="field">Category<select name="category"><option value="bug">Bug</option><option value="suggestion">Suggestion</option><option value="account">Account</option><option value="other">Other</option></select></label>
                            <label class="field" for="feedback-message">We hear you<textarea id="feedback-message" name="message" maxlength="2000" rows="5" placeholder="Share your thoughts with us…" required></textarea></label>
                            <button class="btn settings-action" type="submit">Send feedback</button>
                            <p class="settings-status" id="feedback-status" role="status" aria-live="polite"></p>
                        </form>
                    </section>

                    <section class="settings-section settings-account-actions" aria-labelledby="account-actions-title">
                        <div>
                            <h2 id="account-actions-title">Account</h2>
                            <p class="settings-help">Sign out or permanently remove your account and its associated data.</p>
                        </div>
                        <form method="post" action="logout.php" class="settings-form"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><button class="btn settings-action" type="submit">Log out</button></form>
                        <p class="settings-status" id="logout-status" role="status" aria-live="polite"></p>
                        <form class="settings-form settings-delete-form" id="delete-account-form" data-csrf="<?= e(csrfToken()) ?>" action="settings-actions.php" method="post">
                            <label class="field" for="delete-password">Confirm your password to delete your account<input id="delete-password" name="password" type="password" autocomplete="current-password" required></label>
                            <label class="field" for="delete-confirmation">Type DELETE to confirm<input id="delete-confirmation" name="confirmation" required></label>
                            <button class="btn settings-action btn--danger" type="submit" disabled>Delete account</button>
                            <p class="settings-status" id="delete-status" role="status" aria-live="polite"></p>
                        </form>
                    </section>
                </section>
            </div>
        </main>
    </div>
    <script src="theme.js"></script>
    <script src="validation.js"></script>
    <script src="settings.js"></script>
</body>
</html>
