<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel\Dashboard;

use Magento\Framework\App\ResourceConnection;
use Nebula\Theme\Model\Dashboard\SalesOverviewProvider;
use Nebula\Theme\Model\Dashboard\Service\FixedScope;
use Nebula\Theme\ViewModel\Dashboard\SalesChart;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class SalesChartTest extends TestCase
{
    use SalesWidgetServices;

    /**
     * Today is 14 August.
     *
     * @param list<array<string, mixed>> $rows
     * @param int $days
     * @return array<string, mixed>|null
     */
    private function chart(array $rows, int $days = 2): ?array
    {
        return $this->chartFrom($this->database($rows), $days);
    }

    /**
     * @param ResourceConnection $database
     * @param int $days
     * @return array<string, mixed>|null
     */
    private function chartFrom(ResourceConnection $database, int $days = 2): ?array
    {
        $chart = new SalesChart(
            $this->widgetScope(),
            $this->figures(),
            new SalesOverviewProvider(
                $database,
                $this->storeScope(),
                $this->orderStatePolicy(),
                $this->periodResolver(),
                $this->moneyFormatter(),
                $this->dailyFigures($database)
            ),
            $this->moneyFormatter(),
            $this->trend()
        );

        return $chart->getChart(new FixedScope($days));
    }

    public function testBothPeriodsShareOneScale(): void
    {
        $chart = $this->chart([
            ['day' => '2026-08-11', 'revenue' => '400', 'orders' => '1'],
            ['day' => '2026-08-13', 'revenue' => '100', 'orders' => '1'],
            ['day' => '2026-08-14', 'revenue' => '200', 'orders' => '1'],
        ]);

        self::assertNotNull($chart);
        self::assertSame(['USD 400', 'USD 300', 'USD 200', 'USD 100', 'USD 0'], $chart['amounts']);
        self::assertSame('M0 75L100 50', $chart['path']);
        self::assertSame('M0 0L100 100', $chart['previous_path']);
        self::assertSame('Total sales USD 300.00, in the period before USD 400.00.', $chart['description']);
        self::assertSame(
            [
                'x' => 50.0,
                'width' => 50.0,
                'date' => '14 Aug',
                'amount' => 'USD 200.00',
                'previous_date' => '12 Aug',
                'previous_amount' => 'USD 0.00',
            ],
            $chart['points'][1]
        );
        self::assertFalse($chart['weekly']);
    }

    public function testASmallPeakKeepsItsCents(): void
    {
        $chart = $this->chart([['day' => '2026-08-14', 'revenue' => '9.50', 'orders' => '1']]);

        self::assertNotNull($chart);
        self::assertSame(['USD 10.00', 'USD 7.50', 'USD 5.00', 'USD 2.50', 'USD 0.00'], $chart['amounts']);
    }

    public function testNoSalesDrawsNothing(): void
    {
        $chart = $this->chart([]);

        self::assertNotNull($chart);
        self::assertSame(['', ''], [$chart['path'], $chart['previous_path']]);
    }

    public function testAYearHasAPointPerWeekAndFiveDates(): void
    {
        $chart = $this->chart([['day' => '2026-08-14', 'revenue' => '70', 'orders' => '1']], 365);

        self::assertNotNull($chart);
        self::assertTrue($chart['weekly']);
        self::assertCount(52, $chart['points']);
        self::assertEqualsWithDelta(100.0, array_sum(array_column($chart['points'], 'width')), 0.5);
        self::assertCount(5, $chart['dates']);
        self::assertSame([0.0, 100.0], [$chart['dates'][0]['x'], $chart['dates'][4]['x']]);
        self::assertSame('Aug 8', $chart['dates'][4]['label']);
    }

    public function testOneDayIsALevelLine(): void
    {
        $chart = $this->chart([['day' => '2026-08-14', 'revenue' => '100', 'orders' => '1']], 1);

        self::assertNotNull($chart);
        self::assertSame('M0 0h100', $chart['path']);
        self::assertCount(1, $chart['dates']);
    }

    /**
     * Admins share the cache, so a role without the right must not even get figures that are in it.
     */
    public function testARoleWithoutTheSalesRightGetsNothing(): void
    {
        $this->maySeeSales = false;
        $this->cached = '{"summary":{"revenue":1}}';

        self::assertNull($this->chart([['day' => '2026-08-14', 'revenue' => '100', 'orders' => '1']]));
        self::assertSame([], $this->queries);
    }

    public function testAFailingQueryIsLoggedAndHidesTheChart(): void
    {
        $broken = $this->createStub(ResourceConnection::class);
        $broken->method('getConnection')->willThrowException(new \RuntimeException('gone'));
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->logger->expects(self::once())->method('error');

        self::assertNull($this->chartFrom($broken));
    }
}
