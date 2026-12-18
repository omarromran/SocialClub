<?php

use PHPUnit\Framework\TestCase;
use SocialClub\Services\Bm25SearchService;

require_once __DIR__ . '/../backend/app/Services/Bm25SearchService.php';

final class Bm25SearchServiceTest extends TestCase
{
    public function testMoreRelevantPostRanksFirst(): void
    {
        $rows = [
            ['id' => 1, 'created_at' => '2026-01-02'],
            ['id' => 2, 'created_at' => '2026-01-01'],
        ];

        $this->assertSame([2, 1], array_column(Bm25SearchService::orderRows($rows, [2, 1]), 'id'));
    }

    public function testNewAndDeletedRowsFollowTheCurrentRankedSnapshot(): void
    {
        $rows = [['id' => 3, 'created_at' => '2026-01-03'], ['id' => 4, 'created_at' => '2026-01-04']];
        $ordered = Bm25SearchService::orderRows($rows, [4, 3]);

        $this->assertSame([4, 3], array_column($ordered, 'id'));
        $this->assertNotContains(5, array_column($ordered, 'id'));
    }

    public function testOnlyRowsAlreadyAllowedBySqlCanBeRanked(): void
    {
        $visibleRows = [['id' => 10, 'created_at' => '2026-01-01']];

        $this->assertSame([10], array_column(Bm25SearchService::orderRows($visibleRows, [99, 10]), 'id'));
    }
}
