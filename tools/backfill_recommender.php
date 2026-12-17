<?php
if (PHP_SAPI !== 'cli') exit("CLI only\n");
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/recommender.php';
$db = getDB();
foreach ($db->query('SELECT id FROM posts ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) as $postId) indexPost((int) $postId);
$db->exec('DELETE FROM user_persona');
$events = $db->query("SELECT user_id, post_id, 1 weight FROM likes UNION ALL SELECT user_id, post_id, 3 FROM comments WHERE is_removed=0 UNION ALL SELECT user_id, post_id, 4 FROM shares ORDER BY user_id")->fetchAll();
foreach ($events as $event) updatePersona((int) $event['user_id'], (int) $event['post_id'], (float) $event['weight']);
echo "Recommendation backfill complete.\n";
