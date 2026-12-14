<?php
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Database test is available only from localhost.');
}

require_once __DIR__ . '/config/db.php';

$db = getDB();
$tableQuery = $db->prepare('SHOW TABLES');
$tableQuery->execute();
$tables = $tableQuery->fetchAll(PDO::FETCH_COLUMN);

$userCountQuery = $db->prepare('SELECT COUNT(*) FROM users');
$userCountQuery->execute();
$featureCountQuery = $db->prepare('SELECT COUNT(*) FROM features');
$featureCountQuery->execute();

echo '<h1>Connected OK</h1>';
echo '<h2>Tables</h2><ul>';
foreach ($tables as $table) {
    echo '<li>' . htmlspecialchars($table, ENT_QUOTES, 'UTF-8') . '</li>';
}
echo '</ul>';
echo '<p>Users: ' . (int) $userCountQuery->fetchColumn() . '</p>';
echo '<p>Features: ' . (int) $featureCountQuery->fetchColumn() . '</p>';
