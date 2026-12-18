<?php
require_once __DIR__ . '/../Models/auth.php';
require_once __DIR__ . '/../Models/security.php';
$user = currentUser();
if (!$user) {
    jsonResponse(['error' => 'Authentication required.'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf'] ?? null)) jsonResponse(['error' => 'Invalid request.'], 403);
$db = getDB();
$action = (string) ($_POST['action'] ?? '');
$ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);

function settingsPasswordValid(string $password): bool { return strlen($password) >= 8 && strlen($password) <= 72 && preg_match('/[A-Za-z]/', $password) && preg_match('/[0-9]/', $password); }
function settingsAttempt(PDO $db, int $userId, string $ip, bool $success): void { $q = $db->prepare('INSERT INTO login_attempts (user_id, ip_address, success) VALUES (?, ?, ?)'); $q->execute([$userId, $ip, $success ? 1 : 0]); }

try {
    if ($action === 'change_password') {
        if (passwordChangeLocked($user)) jsonResponse(['error' => 'Password changes are temporarily locked by an administrator.'], 423);
        $recent = $db->prepare('SELECT COUNT(*) FROM login_attempts WHERE user_id = ? AND success = 0 AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)'); $recent->execute([$user['id']]);
        if ((int) $recent->fetchColumn() >= 5) jsonResponse(['error' => 'Too many failed attempts. Try again in 15 minutes.'], 429);
        $current = (string) ($_POST['current_password'] ?? $_POST['currentPassword'] ?? ''); $new = (string) ($_POST['new_password'] ?? $_POST['newPassword'] ?? ''); $confirm = (string) ($_POST['confirm_password'] ?? $_POST['confirmPassword'] ?? '');
        if (!password_verify($current, $user['password_hash'])) { settingsAttempt($db, (int) $user['id'], $ip, false); jsonResponse(['error' => 'The current password is incorrect.'], 422); }
        if (!settingsPasswordValid($new)) jsonResponse(['error' => 'Password must be 8-72 bytes and include a letter and a number.'], 422);
        if ($new !== $confirm) jsonResponse(['error' => 'Passwords do not match.'], 422);
        if (password_verify($new, $user['password_hash'])) jsonResponse(['error' => 'The new password must differ from the current password.'], 422);
        $q = $db->prepare('UPDATE users SET password_hash = ?, password_changed_at = NOW() WHERE id = ?'); $q->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]); settingsAttempt($db, (int) $user['id'], $ip, true); startSession(); session_regenerate_id(true); jsonResponse(['ok' => true, 'message' => 'Password updated successfully.']);
    }
    if ($action === 'feedback') {
        $category = (string) ($_POST['category'] ?? ''); $message = trim((string) ($_POST['message'] ?? ''));
        if (!in_array($category, ['bug', 'suggestion', 'account', 'other'], true)) jsonResponse(['error' => 'Choose a valid feedback category.'], 422);
        if (strlen($message) < 10 || strlen($message) > 1000) jsonResponse(['error' => 'Feedback must be between 10 and 1000 characters.'], 422);
        $q = $db->prepare('SELECT COUNT(*) FROM feedback WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)'); $q->execute([$user['id']]); if ((int) $q->fetchColumn() >= 5) jsonResponse(['error' => 'You have reached the feedback limit. Try again later.'], 429);
        $q = $db->prepare('INSERT INTO feedback (user_id, category, message) VALUES (?, ?, ?)'); $q->execute([$user['id'], $category, $message]); jsonResponse(['ok' => true, 'message' => 'Thanks for your feedback.']);
    }
    if ($action === 'delete_account') {
        if ($user['role'] === 'admin') jsonResponse(['error' => 'Admin accounts cannot be deleted. Have another admin demote this account first.'], 403);
        if (!password_verify((string) ($_POST['password'] ?? ''), $user['password_hash'])) jsonResponse(['error' => 'The current password is incorrect.'], 422);
        if (strtoupper(trim((string) ($_POST['confirmation'] ?? ''))) !== 'DELETE') jsonResponse(['error' => 'Type DELETE to confirm account deletion.'], 422);
        $media = $db->prepare('SELECT media_url FROM posts WHERE user_id = ? AND media_url IS NOT NULL'); $media->execute([$user['id']]); $mediaPaths = $media->fetchAll(PDO::FETCH_COLUMN); $avatar = $user['avatar'];
        $db->beginTransaction();
        foreach (['notifications' => 'user_id = ? OR from_user_id = ?', 'reports' => 'reporter_id = ?', 'messages' => 'sender_id = ? OR receiver_id = ?'] as $table => $where) { $params = $table === 'notifications' || $table === 'messages' ? [$user['id'], $user['id']] : [$user['id']]; $db->prepare("DELETE FROM $table WHERE $where")->execute($params); }
        $db->prepare('DELETE FROM users WHERE id = ?')->execute([$user['id']]);
        $db->commit(); foreach ($mediaPaths as $path) cleanupPostMedia($path); if ($avatar) { $root = realpath(__DIR__ . '/../../../uploads/avatars'); $file = realpath(__DIR__ . '/../../../' . ltrim($avatar, '/')); if ($root && $file && str_starts_with($file, $root . DIRECTORY_SEPARATOR) && is_file($file)) @unlink($file); } logoutUser(); startSession(); $_SESSION['login_flash'] = 'Your account was deleted.'; jsonResponse(['ok' => true, 'redirect' => 'login.php']);
    }
    jsonResponse(['error' => 'Unknown settings action.'], 400);
} catch (Throwable $error) { if ($db->inTransaction()) $db->rollBack(); jsonResponse(['error' => 'Unable to complete this request.'], 500); }
