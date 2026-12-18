<?php

namespace SocialClub\Services;

use PDO;
use Throwable;

/**
 * Small TNTSearch adapter. The database remains the source of truth; the
 * disposable SQLite index is rebuilt from live rows for each query so post
 * creates, genre updates, and deletes are immediately reflected.
 */
final class Bm25SearchService
{
    private const INDEX_NAME = 'socialclub-posts.index';

    public function __construct(private readonly string $projectRoot)
    {
    }

    /** @return array<int, int>|null Null means the caller should use its fallback. */
    public function rankPostIds(PDO $db, string $query, int $limit = 5000): ?array
    {
        $query = trim($query);
        if ($query === '') return [];

        $autoload = $this->projectRoot . '/vendor/autoload.php';
        if (!is_file($autoload)) return null;
        require_once $autoload;

        try {
            $storage = $this->projectRoot . '/backend/storage/search';
            if (!is_dir($storage) && !mkdir($storage, 0775, true) && !is_dir($storage)) return null;

            $indexPath = $storage . '/' . self::INDEX_NAME;
            if (is_file($indexPath)) unlink($indexPath);

            $tnt = new \TeamTNT\TNTSearch\TNTSearch();
            $tnt->loadConfig([
                'driver' => 'mysql',
                'host' => getenv('SOCIALCLUB_DB_HOST') ?: '127.0.0.1',
                'database' => getenv('SOCIALCLUB_DB_NAME') ?: 'socialclub',
                'username' => getenv('SOCIALCLUB_DB_USER') ?: 'root',
                'password' => getenv('SOCIALCLUB_DB_PASSWORD') ?: '',
                'storage' => $storage . '/',
            ]);

            $indexer = $tnt->createIndex(self::INDEX_NAME);
            $indexer->query(
                "SELECT p.id, CONCAT_WS(' ', p.content, p.genre, p.link_title, p.media_alt, u.username) AS document
                 FROM posts p INNER JOIN users u ON u.id = p.user_id"
            );
            $indexer->run();

            $tnt->selectIndex(self::INDEX_NAME);
            $result = $tnt->search($query, max(1, $limit));
            return array_map('intval', $result['ids'] ?? []);
        } catch (Throwable $error) {
            error_log('BM25 search fallback: ' . $error->getMessage());
            return null;
        }
    }

    /** Stable ordering helper kept independent of the database for focused tests. */
    public static function orderRows(array $rows, array $rankedIds): array
    {
        $rank = array_flip(array_map('intval', $rankedIds));
        usort($rows, static function (array $left, array $right) use ($rank): int {
            $leftRank = $rank[(int) $left['id']] ?? PHP_INT_MAX;
            $rightRank = $rank[(int) $right['id']] ?? PHP_INT_MAX;
            return ($leftRank <=> $rightRank)
                ?: (strcmp((string) ($right['created_at'] ?? ''), (string) ($left['created_at'] ?? '')))
                ?: ((int) $right['id'] <=> (int) $left['id']);
        });
        return $rows;
    }
}
