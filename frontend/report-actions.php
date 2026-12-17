<?php
require_once __DIR__ . '/../includes/auth.php';
$user = requireLogin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf'] ?? null)) {
    http_response_code(403);
    exit('Invalid request.');
}
$db = getDB();
$action = (string) ($_POST['action'] ?? '');
$reportId = filter_var($_POST['report_id'] ?? null, FILTER_VALIDATE_INT);
if ($action === 'resolve') {
    $admin = requireAdmin();
    if (!$reportId) {
        http_response_code(400);
        exit('Invalid report.');
    }
    try {
        $db->beginTransaction();
        $resolve = $db->prepare('UPDATE reports SET status = ? WHERE id = ? AND status = ?');
        $resolve->execute(['resolved', $reportId, 'open']);
        if ($resolve->rowCount() !== 1) {
            throw new RuntimeException('Report not found or already resolved.');
        }
        $audit = $db->prepare('INSERT INTO admin_actions (admin_id, action, target_type, target_id, reason) VALUES (?, ?, ?, ?, ?)');
        $audit->execute([$admin['id'], 'resolve_report', 'report', $reportId, null]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        http_response_code(400);
        exit($error instanceof RuntimeException ? $error->getMessage() : 'Could not resolve report.');
    }
    redirect('admin.php?content_tab=reported#content');
}
if ($action !== 'report' || !in_array($_POST['target_type'] ?? '', ['post', 'comment'], true)) {
    http_response_code(400);
    exit('Invalid report action.');
}
$targetType = $_POST['target_type'];
$targetId = filter_var($_POST['target_id'] ?? null, FILTER_VALIDATE_INT);
$reason = trim((string) ($_POST['reason'] ?? ''));
if (!$targetId || !in_array($reason, ['spam', 'harassment', 'hate', 'other'], true)) {
    http_response_code(422);
    exit('Invalid report.');
}
$query = $db->prepare($targetType === 'post'
    ? 'SELECT id FROM posts WHERE id = ? AND is_removed = 0 LIMIT 1'
    : 'SELECT id FROM comments WHERE id = ? AND is_removed = 0 LIMIT 1');
$query->execute([$targetId]);
if (!$query->fetch()) {
    http_response_code(404);
    exit('Content not found.');
}
try {
    if ($targetType === 'post') {
        $insert = $db->prepare('INSERT INTO reports (reporter_id, post_id, reason) VALUES (?, ?, ?)');
    } else {
        $insert = $db->prepare('INSERT INTO reports (reporter_id, comment_id, reason) VALUES (?, ?, ?)');
    }
    $insert->execute([$user['id'], $targetId, $reason]);
} catch (PDOException $error) {
    if ((int) $error->errorInfo[1] === 1062) {
        http_response_code(409);
        exit('You already reported this content.');
    }
    throw $error;
}
$returnTo = trim((string) ($_POST['return_to'] ?? 'index.php'));
if (!preg_match('/^(index\.php|post\.php\?id=\d+|profile\.php(?:\?user=[A-Za-z0-9_.~-]+)?|search\.php(?:\?q=[^#]*)?)$/', $returnTo)) {
    $returnTo = 'index.php';
}
redirect($returnTo);
