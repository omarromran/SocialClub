<?php
require_once __DIR__ . '/../Models/auth.php';
require_once __DIR__ . '/../Models/recommender.php';
$user = requireLogin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf'] ?? null)) jsonResponse(['error' => 'Invalid request.'], 403);
$postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
if (!$postId) jsonResponse(['error' => 'Invalid post.'], 422);
$db = getDB();
$q = $db->prepare('SELECT id FROM posts WHERE id=? AND is_removed=0'); $q->execute([$postId]);
if (!$q->fetchColumn()) jsonResponse(['error' => 'Not found.'], 404);
$db->prepare('INSERT INTO post_views (user_id,post_id,last_viewed_at) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE last_viewed_at=NOW()')->execute([$user['id'],$postId]);
try { updatePersona((int)$user['id'], $postId, .25); } catch (Throwable $e) { error_log('View recommendation hook: ' . $e->getMessage()); }
jsonResponse(['ok' => true]);
