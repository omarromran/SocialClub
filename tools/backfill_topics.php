<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only\n"); }
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/recommendation.php';
$db = getDB();
$rows = $db->query('SELECT id, content FROM posts ORDER BY id')->fetchAll();
$count = 0;
foreach ($rows as $row) { storePostTopics((int)$row['id'], extractTopics((string)($row['content'] ?? ''))); $count++; }
echo "Backfilled topics for {$count} posts.\n";
