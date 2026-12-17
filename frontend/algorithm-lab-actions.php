<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/algorithm_lab.php';
$admin = requireAdmin(); startSession();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf'] ?? null)) { http_response_code(403); exit('Invalid request.'); }
$userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT); $postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT); $action = (string)($_POST['action'] ?? '');
if (!$userId || !in_array($action, ['simulate','apply','reset'], true)) { http_response_code(400); exit('Invalid lab action.'); }
if ($action === 'reset') { unset($_SESSION['lab_simulation']); }
else {
    $db=getDB(); $q=$db->prepare('SELECT id FROM posts WHERE id=? LIMIT 1');$q->execute([$postId]);if(!$q->fetch()){http_response_code(404);exit('Post not found.');}
    if ($action === 'apply') { try { updatePersona($userId,$postId,1); } catch(Throwable $e) { error_log('Algorithm Lab apply: '.$e->getMessage()); } unset($_SESSION['lab_simulation']); }
    else $_SESSION['lab_simulation']=['user_id'=>$userId,'post_id'=>$postId];
}
header('Location: admin.php?lab_user='.$userId.'#algorithm-lab'); exit;
