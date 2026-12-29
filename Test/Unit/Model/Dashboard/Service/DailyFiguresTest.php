<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard\Service;

use Nebula\Theme\Test\Unit\Model\Dashboard\WidgetDataServices;
use PHPUnit\Framework\TestCase;

class DailyFiguresTest extends TestCase
{
    use WidgetDataServices;

    public function testOneQueryCoversBothPeriodsAndLeavesOutTheRestOfTheDayBetweenThem(): void
    {
        $database = $this->database();
        $this->dailyFigures($database)->fetch(
            $database->getConnection()->select(),
            'o.created_at',
            $this->periodResolver()->lastDays(7),
            ['orders' => 0]
        );

        $this->assertCount(1, $this->queries);
        $this->assertStringContainsString("(o.created_at >= '2026-08-01 00:00:00')", $this->queries[0]);
        $this->assertStringContainsString(
            "(o.created_at < '2026-08-07 12:00:00' OR o.created_at >= '2026-08-08 00:00:00')",
            $this->queries[0]
        );
        $this->assertStringEndsWith('GROUP BY day', $this->queries[0]);
    }

    public function testDaysWithoutRowsAreFilledAndValuesTakeTheTypeOfTheEmptyValue(): void
    {
        $database = $this->database([['day' => '2026-08-13', 'orders' => '4', 'revenue' => '12.5000']]);
        $days = $this->dailyFigures($database)->fetch(
            $database->getConnection()->select(),
            'o.created_at',
            $this->periodResolver()->lastDays(2),
            ['orders' => 0, 'revenue' => 0.0]
        );

        $this->assertSame(
            [
                ['date' => '2026-08-13', 'label' => 'Aug 13', 'orders' => 4, 'revenue' => 12.5],
                ['date' => '2026-08-14', 'label' => 'Aug 14', 'orders' => 0, 'revenue' => 0.0],
            ],
            $days['current']
        );
        $this->assertSame(['2026-08-11', '2026-08-12'], array_column($days['previous'], 'date'));
    }
}
