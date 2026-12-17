<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/recommendation.php';
require_once __DIR__ . '/../includes/recommender.php';
$user = requireLogin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf'] ?? null)) jsonResponse(['error'=>'Invalid request.'], 403);
$postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
if (!$postId) jsonResponse(['error'=>'Invalid post.'], 422);
$db=getDB(); $q=$db->prepare('SELECT id FROM posts WHERE id=? AND is_removed=0 LIMIT 1'); $q->execute([$postId]);
if (!$q->fetch()) jsonResponse(['error'=>'Post not found.'], 404);
$db->prepare('INSERT IGNORE INTO hidden_posts (user_id,post_id) VALUES (?,?)')->execute([$user['id'],$postId]);
try { updatePersona((int)$user['id'], $postId, -5); } catch (Throwable $error) { error_log('Recommendation not-interested hook: ' . $error->getMessage()); }
jsonResponse(['ok'=>true,'post_id'=>$postId]);
