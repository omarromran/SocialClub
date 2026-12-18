<?php
require_once __DIR__ . '/../backend/app/Models/auth.php';
requireAdmin();
$userId = filter_var($_GET['user_id'] ?? null, FILTER_VALIDATE_INT);
header('Content-Type: application/json; charset=utf-8');
if (!$userId) { http_response_code(400); echo json_encode(['error' => 'Invalid user.']); exit; }
$db = getDB();
$q = $db->prepare('SELECT id, username, email, created_at FROM users WHERE id = ? LIMIT 1');
$q->execute([$userId]); $member = $q->fetch();
if (!$member) { http_response_code(404); echo json_encode(['error' => 'User not found.']); exit; }
$q = $db->prepare('SELECT genre, score, updated_at FROM user_genre_scores WHERE user_id = ? ORDER BY score DESC, genre ASC');
$q->execute([$userId]); $scores = $q->fetchAll();
$q = $db->prepare('SELECT p.id, p.content, p.genre, p.created_at, (SELECT COUNT(*) FROM likes l WHERE l.post_id=p.id) likes, (SELECT COUNT(*) FROM comments c WHERE c.post_id=p.id AND c.is_removed=0) comments, (SELECT COUNT(*) FROM shares s WHERE s.post_id=p.id) shares FROM posts p WHERE p.user_id=? ORDER BY p.created_at DESC LIMIT 30');
$q->execute([$userId]); $posts = $q->fetchAll();
$q = $db->prepare('SELECT "like" interaction,p.id post_id,p.content,p.genre,l.created_at FROM likes l JOIN posts p ON p.id=l.post_id WHERE l.user_id=? UNION ALL SELECT "comment" interaction,p.id post_id,p.content,p.genre,c.created_at FROM comments c JOIN posts p ON p.id=c.post_id WHERE c.user_id=? AND c.is_removed=0 UNION ALL SELECT "share" interaction,p.id post_id,p.content,p.genre,s.created_at FROM shares s JOIN posts p ON p.id=s.post_id WHERE s.user_id=? ORDER BY created_at DESC LIMIT 60');
$q->execute([$userId, $userId, $userId]); $interactions = $q->fetchAll();
echo json_encode(['user' => $member, 'scores' => $scores, 'posts' => $posts, 'interactions' => $interactions], JSON_UNESCAPED_UNICODE);
