<?php
require_once __DIR__ . '/../includes/recommender.php';
function check(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
$vectors = [textToVector(''), textToVector('😀🌍'), textToVector('رياضة كرة القدم العربية'), textToVector(str_repeat('#sports #football ', 100)), textToVector(str_repeat('technology ', 500))];
foreach ($vectors as $vector) { $length = sqrt(array_sum(array_map(static fn($v) => $v * $v, $vector))); check(!$vector || abs($length - 1) < 0.0001, 'vectors are normalized'); }
$same = textToVector('sports football'); check(abs(cosine($same, $same) - 1) < 0.0001, 'identical cosine'); check(cosine(textToVector('sports'), textToVector('cooking')) === 0.0, 'unrelated cosine');
echo "Recommendation unit smoke tests passed. Database integration checks require the migration and a configured MySQL database.\n";
