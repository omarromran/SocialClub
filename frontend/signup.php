<?php
require_once __DIR__ . '/../includes/auth.php';

startSession();
$loggedInUser = currentUser();
if ($loggedInUser) {
    redirect($loggedInUser['role'] === 'admin' ? 'admin.php' : 'index.php');
}

$signupError = '';
$email = '';
$usernameValue = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $usernameValue = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirmPassword'] ?? '';

    if (!verifyCsrf($_POST['csrf'] ?? null)) {
        $signupError = 'Invalid request.';
    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $usernameValue)) {
        $signupError = 'Username must be 3-30 letters, numbers, or underscores.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $signupError = 'Enter a valid email address.';
    } elseif (strlen($password) < 8) {
        $signupError = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirmPassword) {
        $signupError = 'Passwords do not match.';
    } else {
        $exists = getDB()->prepare('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1');
        $exists->execute([$usernameValue, $email]);
        if ($exists->fetch()) {
            $signupError = 'Username or email already exists.';
        } else {
            $insert = getDB()->prepare('INSERT INTO users (username, email, password_hash, role) VALUES (?, ?, ?, ?)');
            $insert->execute([$usernameValue, $email, password_hash($password, PASSWORD_DEFAULT), 'user']);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) getDB()->lastInsertId();
            redirect('index.php');
        }
    }
}
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&family=Space+Grotesk:wght@700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/tokens.css"><link rel="stylesheet" href="assets/css/base.css"><link rel="stylesheet" href="assets/css/components.css">
  <title>Sign up Â· The Social Club</title>
</head>
<body>
  <main class="auth-shell"><section class="auth-card" aria-labelledby="page-title">
    <div class="auth-header"><a class="wordmark" href="../index.php">The Social Club</a><button class="theme-toggle" type="button" data-theme-toggle aria-label="Toggle theme">â—</button></div>
    <h1 id="page-title">Create account</h1>
    <form class="auth-form" id="signup-form" method="post" action="signup.php">
      <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
      <label class="field">Email<input type="email" name="email" value="<?= e($email) ?>" autocomplete="email" required></label>
      <label class="field">Username<input id="username" name="username" value="<?= e($usernameValue) ?>" autocomplete="username" required minlength="3"></label>
      <small class="validation" id="username-message" aria-live="polite"></small>
      <label class="field">Password<input type="password" name="password" autocomplete="new-password" required minlength="8"></label>
      <label class="field">Confirm password<input type="password" name="confirmPassword" autocomplete="new-password" required minlength="8"></label>
      <p class="message" role="alert"><?= e($signupError) ?></p><button class="btn" type="submit">Sign up</button>
    </form>
    <p class="helper">Already registered? <a href="login.php">Log in</a></p>
  </section></main>
  <script src="theme.js"></script><script src="validation.js"></script><script src="signup.js"></script>
</body>
</html>
