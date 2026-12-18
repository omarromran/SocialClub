<?php
require_once __DIR__ . '/../backend/app/Models/auth.php';
$user = currentUser();
if (!$user) {
    redirect('login.php');
}

$profileMessage = '';
$profileMessageType = '';
$bio = (string) ($user['bio'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bio = trim($_POST['bio'] ?? '');

    if (!verifyCsrf($_POST['csrf'] ?? null)) {
        $profileMessage = 'Invalid request.';
    } elseif (strlen($bio) > 160) {
        $profileMessage = 'Bio must be 160 characters or fewer.';
    } else {
        $avatar = $user['avatar'];
        $removeAvatar = ($_POST['removeProfilePicture'] ?? '') === '1';
        $upload = $_FILES['profilePicture'] ?? null;

        if ($removeAvatar) {
            $avatar = null;
        }

        if ($upload && $upload['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($upload['error'] !== UPLOAD_ERR_OK) {
                $profileMessage = 'The profile photo could not be uploaded.';
            } elseif ($upload['size'] > 5 * 1024 * 1024) {
                $profileMessage = 'The profile photo must be 5 MB or smaller.';
            } else {
                $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
                $mimeType = $fileInfo ? finfo_file($fileInfo, $upload['tmp_name']) : false;
                if ($fileInfo) {
                    finfo_close($fileInfo);
                }

                $extensions = [
                    'image/jpeg' => '.jpg',
                    'image/png' => '.png',
                    'image/webp' => '.webp',
                ];

                if (!isset($extensions[$mimeType])) {
                    $profileMessage = 'Use a JPG, PNG, or WebP profile photo.';
                } else {
                    $avatarDirectory = __DIR__ . '/../uploads/avatars';
                    if (!is_dir($avatarDirectory)) {
                        mkdir($avatarDirectory, 0755, true);
                    }

                    $filename = bin2hex(random_bytes(16)) . $extensions[$mimeType];
                    $target = $avatarDirectory . '/' . $filename;
                    if (!move_uploaded_file($upload['tmp_name'], $target)) {
                        $profileMessage = 'The profile photo could not be saved.';
                    } else {
                        $avatar = 'uploads/avatars/' . $filename;
                    }
                }
            }
        }

        if ($profileMessage === '') {
            $update = getDB()->prepare('UPDATE users SET bio = ?, avatar = ? WHERE id = ?');
            $update->execute([$bio, $avatar, $user['id']]);
            $user = currentUser();
            $profileMessage = 'Profile saved.';
            $profileMessageType = 'message--success';
        }
    }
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
    <title>Edit profile · The Social Club</title>
</head>
<body>
    <div class="app-shell">
        <?php require __DIR__ . '/../backend/app/Views/partials/nav.php'; ?>
        <main class="app-main">
            <div class="app-main__content">
                <section class="page-panel">
                    <h1 class="page-panel__title">Edit profile</h1>
                    <form class="page-form" id="profile-form" method="post" action="edit-profile.php" enctype="multipart/form-data">
                        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="removeProfilePicture" id="remove-profile-picture-value" value="0">
                        <label class="field">Profile picture<input id="profile-picture" name="profilePicture" type="file" accept="image/jpeg,image/png,image/webp"></label>
                        <?php if (avatarUrl($user['avatar'] ?? null)): ?>
                            <img class="profile-picture-preview" id="profile-picture-preview" src="<?= avatarUrl($user['avatar'] ?? null) ?>" alt="Current profile picture">
                        <?php else: ?>
                            <img class="profile-picture-preview" id="profile-picture-preview" alt="" hidden>
                        <?php endif; ?>
                        <button class="btn btn--outline profile-picture-remove" id="remove-profile-picture" type="button"<?= empty($user['avatar']) ? ' hidden' : '' ?>>Remove profile picture</button>
                        <label class="field">Bio<textarea id="bio" name="bio" maxlength="160" rows="5" placeholder="Tell people about yourself"><?= e($bio) ?></textarea></label>
                        <p class="message <?= e($profileMessageType) ?>" role="alert"><?= e($profileMessage) ?></p>
                        <button class="btn" type="submit">Save profile</button>
                    </form>
                </section>
            </div>
        </main>
    </div>
    <script src="theme.js"></script>
    <script src="validation.js"></script>
    <script src="edit-profile.js"></script>
</body>
</html>
