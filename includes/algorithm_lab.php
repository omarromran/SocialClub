<?php
require_once __DIR__ . '/recommender.php';

function labGroundTruth(): array
{
    $file = __DIR__ . '/../tools/seed_ground_truth.json';
    if (!is_file($file)) return [];
    $data = json_decode((string) file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function labUsers(PDO $db): array
{
    $q = $db->query("SELECT id, username, email FROM users WHERE email LIKE '%@demo.local' ORDER BY username");
    return $q->fetchAll();
}

function labTopic(string $text): string
{
    $topics = ['football'=>['football','soccer','ahly','zamalek','goal'],'cooking'=>['cooking','recipe','koshary','pasta','kitchen'],'technology'=>['technology','php','mysql','coding','database'],'travel'=>['travel','cairo','beach','trip','adventure'],'music'=>['music','guitar','song','concert','melody'],'fitness'=>['fitness','workout','running','gym','yoga'],'gaming'=>['gaming','console','quest','esports','controller'],'movies'=>['movies','film','cinema','actor','director'],'fashion'=>['fashion','style','outfit','dress','model'],'business'=>['business','startup','market','finance','company']];
    $text = mb_strtolower($text, 'UTF-8'); $best = 'general'; $score = 0;
    foreach ($topics as $topic => $words) { $hits = 0; foreach ($words as $word) $hits += substr_count($text, $word); if ($hits > $score) { $score = $hits; $best = $topic; } }
    return $best;
}

function labStats(PDO $db): array
{
    $keys = ['users','posts','follows','likes','comments','shares']; $out=[];
    foreach ($keys as $key) $out[$key]=(int)$db->query('SELECT COUNT(*) FROM '.$key)->fetchColumn();
    $out['demo_users']=(int)$db->query("SELECT COUNT(*) FROM users WHERE email LIKE '%@demo.local'")->fetchColumn();
    return $out;
}
