<?php
// CLI smoke test; run after applying the migration with a configured local database.
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/recommendation.php';
assert(extractTopics('#PHP and #php database community') === ['php','database','community']);
assert(count(extractTopics(implode(' ', array_map(fn($n) => '#topic'.$n, range(1, 12))))) === 8);
assert(extractTopics('😀 العربية على في #اختبار')[0] === 'اختبار');
echo "Topic extraction assertions passed.\n";
