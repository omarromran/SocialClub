<?php
require_once __DIR__ . '/../includes/auth.php';
$viewer = requireLogin();
$userId = filter_var($_GET['user_id'] ?? null, FILTER_VALIDATE_INT); $type = $_GET['type'] ?? ''; $page = max(1, (int) ($_GET['page'] ?? 1));
if (!$userId || !in_array($type, ['followers','following'], true)) jsonResponse(['error' => 'Invalid list request.'], 400);
if (!canViewUserContent((int) $viewer['id'], (int) $userId)) jsonResponse(['error' => 'This account is private.'], 403);
$db = getDB(); $offset = ($page - 1) * 20;
if ($type === 'followers') {
    $query = $db->prepare('SELECT u.id,u.username,u.username AS display_name,u.avatar FROM follows f INNER JOIN users u ON u.id=f.follower_id WHERE f.following_id=? AND f.status="accepted" AND u.status="active" ORDER BY f.created_at DESC LIMIT 20 OFFSET ?');
} else {
    $query = $db->prepare('SELECT u.id,u.username,u.username AS display_name,u.avatar FROM follows f INNER JOIN users u ON u.id=f.following_id WHERE f.follower_id=? AND f.status="accepted" AND u.status="active" ORDER BY f.created_at DESC LIMIT 20 OFFSET ?');
}
$query->bindValue(1, $userId, PDO::PARAM_INT); $query->bindValue(2, $offset, PDO::PARAM_INT); $query->execute(); $rows=[];
foreach ($query as $row) { $row['follow_state'] = getFollowState((int)$viewer['id'], (int)$row['id']); $rows[]=$row; }
jsonResponse(['items'=>$rows, 'has_more'=>count($rows) === 20, 'page'=>$page]);
