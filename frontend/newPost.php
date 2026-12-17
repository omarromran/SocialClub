<?php
require_once __DIR__ . '/../includes/auth.php';
$user = requireLogin();
requireFeature('posting');

$postMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $caption = trim($_POST['caption'] ?? '');

    if (!verifyCsrf($_POST['csrf'] ?? null)) {
        $postMessage = 'Invalid request.';
    } elseif ($caption === '') {
        $postMessage = 'Write something before posting.';
    } elseif (strlen($caption) > 5000) {
        $postMessage = 'Posts must be 5000 characters or fewer.';
    } else {
        $insert = getDB()->prepare('INSERT INTO posts (user_id, content) VALUES (?, ?)');
        $insert->execute([$user['id'], $caption]);
        redirect('index.php');
    }
}
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&family=Space+Grotesk:wght@700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/tokens.css"><link rel="stylesheet" href="assets/css/base.css"><link rel="stylesheet" href="assets/css/components.css"><link rel="stylesheet" href="assets/css/layout.css">
  <title>Add post · The Social Club</title>
</head>
<body>
  <div class="app-shell">
    <?php require __DIR__ . '/../includes/nav.php'; ?>
    <main class="app-main">
      <div class="app-main__content">
        <section class="page-panel" aria-labelledby="page-title">
          <h1 class="page-panel__title" id="page-title">Add post</h1>
          <form class="page-form" id="new-post-form" method="post" action="newPost.php">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <label class="field">Caption<textarea name="caption" rows="6" placeholder="What's happening?" required><?= e($_POST['caption'] ?? '') ?></textarea></label>
            <p class="message" role="alert"><?= e($postMessage) ?></p>
            <button class="btn" type="submit">Post</button>
          </form>
        </section>
      </div>
    </main>
  </div>
  <script src="theme.js"></script>
  <script src="validation.js"></script>
  <script src="newPost.js"></script>
</body>
</html>
