<?php
require_once __DIR__ . '/../backend/app/Models/auth.php';
require_once __DIR__ . '/../backend/app/Models/security.php';
require_once __DIR__ . '/../backend/app/Middleware/InputNormalizationMiddleware.php';

startSession();
$loggedInUser = currentUser();
if ($loggedInUser) {
    redirect($loggedInUser['role'] === 'admin' ? 'admin.php' : 'index.php');
}

$loginError = '';
startSession();
$loginFlash = $_SESSION['login_flash'] ?? '';
unset($_SESSION['login_flash']);
$identifier = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = \SocialClub\Middleware\InputNormalizationMiddleware::identifier($_POST['identifier'] ?? '');
    $password = \SocialClub\Middleware\InputNormalizationMiddleware::password($_POST['password'] ?? '');
    if (!verifyCsrf($_POST['csrf'] ?? null)) {
        $loginError = 'Invalid request.';
    } else {
        $query = getDB()->prepare('SELECT * FROM users WHERE email = ? OR username = ? LIMIT 1');
        $query->execute([$identifier, $identifier]);
        $candidate = $query->fetch();

        if (!empty(securityControls()['login_disabled']) && (!$candidate || $candidate['role'] !== 'admin')) {
            $loginError = 'Logins are temporarily disabled by an administrator.';
        } elseif ($candidate && $candidate['status'] === 'suspended') {
            $loginError = 'This account has been suspended';
        } elseif (!$candidate || !password_verify($password, $candidate['password_hash'])) {
            $loginError = 'Invalid credentials';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $candidate['id'];
            $_SESSION['session_generation'] = sessionGeneration();
            redirect($candidate['role'] === 'admin' ? 'admin.php' : 'index.php');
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
  <title>Log in · The Social Club</title>
</head>
<body>
  <main class="auth-shell">
    <section class="auth-card" aria-labelledby="page-title">
      <div class="auth-header"><a class="wordmark" href="../index.php">The Social Club</a><button class="theme-toggle" type="button" data-theme-toggle aria-label="Toggle theme">◐</button></div>
      <h1 id="page-title">Log in</h1>
      <form class="auth-form" id="login-form" method="post" action="login.php">
        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
        <label class="field">Username or email<input name="identifier" value="<?= e($identifier) ?>" autocomplete="username" required></label>
        <label class="field">Password<input type="password" name="password" autocomplete="current-password" required></label>
        <p class="message" role="alert"><?= e($loginError ?: $loginFlash) ?></p>
        <button class="btn" type="submit">Log in</button>
      </form>
      <p class="helper">Need an account? <a href="signup.php">Sign up</a></p>
    </section>
  </main>
  <script src="theme.js"></script><script src="validation.js"></script><script src="login.js"></script>
</body>
</html>
