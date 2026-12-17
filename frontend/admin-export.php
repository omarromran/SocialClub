<?php
require_once __DIR__ . '/../includes/auth.php'; require_once __DIR__ . '/../includes/analytics.php';
requireAdmin(); $range = in_array($_GET['range'] ?? '7', ['7','30','all'], true) ? $_GET['range'] : '7';
$overview=analyticsOverview($range); $posts=analyticsTopPosts($range); $users=analyticsActiveUsers($range);
header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="socialclub-report-' . $range . '.csv"');
$out=fopen('php://output','w'); $safe=function($value){ $value=(string)$value; return $value!=='' && in_array($value[0],['=','+','-','@'],true) ? "'".$value : $value; }; $row=function(array $values) use($out,$safe){ fputcsv($out,array_map($safe,$values)); };
$row(['Overview']); foreach($overview as $key=>$value){ $row([$key,$value]); } $row([]); $row(['Top posts']); $row(['ID','Author','Score','Likes','Comments','Shares','Content']); foreach($posts as $item){ $row([(int)$item['id'],$item['username'],$item['score'],$item['likes'],$item['comments'],$item['shares'],$item['content']]); } $row([]); $row(['Most active users']); $row(['Username','Score','Posts','Comments','Likes']); foreach($users as $item){ $row([$item['username'],$item['score'],$item['posts'],$item['comments'],$item['likes']]); }
