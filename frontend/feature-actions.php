<?php
require_once __DIR__ . '/../includes/auth.php';
$admin = requireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf'] ?? null)) { http_response_code(403); exit('Invalid request.'); }
$key = trim((string) ($_POST['feature_key'] ?? ''));
$enabled = filter_var($_POST['is_enabled'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1]]);
if ($key === '' || $enabled === false) { http_response_code(400); exit('Invalid feature.'); }
$db = getDB();
$query = $db->prepare('SELECT feature_key FROM features WHERE feature_key = ? LIMIT 1'); $query->execute([$key]);
if (!$query->fetch()) { http_response_code(404); exit('Feature not found.'); }
$update = $db->prepare('UPDATE features SET is_enabled = ?, updated_by = ?, updated_at = NOW() WHERE feature_key = ?'); $update->execute([$enabled, $admin['id'], $key]);
$audit = $db->prepare('INSERT INTO admin_actions (admin_id, action, target_type, target_id, reason) SELECT ?, ?, ?, id, ? FROM features WHERE feature_key = ?'); $audit->execute([$admin['id'], $enabled ? 'enable_feature' : 'disable_feature', 'feature', $key, $key]);
startSession(); $_SESSION['admin_flash'] = ['message' => ($enabled ? 'Feature enabled.' : 'Feature disabled.'), 'error' => false];
redirect('admin.php#features');
