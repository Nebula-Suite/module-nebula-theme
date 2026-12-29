<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard;

use Nebula\Theme\Model\Dashboard\SalesOverviewProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The largest tile on the dashboard: a revenue trend, a headline figure and a percentage against
 * the previous period of the same length.
 *
 * The percentage is the part read hardest and checked least. "Revenue is up 12%" is a claim about
 * two windows being the same length and adjacent. A previous window an hour short, or overlapping
 * the current one, produces a plausible number rather than an obvious fault.
 */
class SalesOverviewProviderTest extends TestCase
{
    use WidgetDataServices;

    private const TODAY = '2026-08-14';
    private const PREVIOUS = '2026-07-01';

    public function testTheHeadlineFiguresAreTheSumOfTheDaysOfThePeriod(): void
    {
        $data = $this->provider([
            $this->day(self::TODAY, 25.0, 1),
            $this->day('2026-08-10', 125.0, 2),
            $this->day(self::PREVIOUS, 60.0, 2),
        ])->getData();

        $this->assertSame(150.0, $data['summary']['revenue']);
        $this->assertSame(3, $data['summary']['orders']);
        $this->assertSame(50.0, $data['summary']['avg_order_value']);
        $this->assertSame(1, $data['summary']['today_orders']);
        $this->assertSame(60.0, $data['summary']['previous_revenue']);
        $this->assertSame(2, $data['summary']['previous_orders']);
        $this->assertSame(30.0, $data['summary']['previous_avg_order_value']);
        $this->assertSame(150.0, $data['summary']['delta_revenue_pct']);
        $this->assertSame(50.0, $data['summary']['delta_orders_pct']);
        $this->assertSame(66.7, $data['summary']['delta_avg_order_value_pct']);
    }

    #[DataProvider('deltas')]
    public function testTheRevenueDeltaAgainstThePreviousWindow(float $now, float $before, float $expected): void
    {
        $data = $this->provider([
            $this->day(self::TODAY, $now, 1),
            $this->day(self::PREVIOUS, $before, 1),
        ])->getData();

        $this->assertSame($expected, $data['summary']['delta_revenue_pct']);
    }

    /**
     * @return array<string, array{float, float, float}>
     */
    public static function deltas(): array
    {
        return [
            'doubled' => [200.0, 100.0, 100.0],
            'halved' => [50.0, 100.0, -50.0],
            'flat' => [100.0, 100.0, 0.0],
            'rounded to one place' => [100.0, 300.0, -66.7],
            // A first period is the case every store hits once, and 0 to anything is not a
            // percentage. 100% is the convention; the alternative is dividing by zero.
            'from nothing to something is 100%' => [100.0, 0.0, 100.0],
            'from nothing to nothing is 0%' => [0.0, 0.0, 0.0],
            'to nothing is -100%' => [0.0, 100.0, -100.0],
        ];
    }

    public function testAStoreWithNoOrdersDoesNotDivideByZero(): void
    {
        $summary = $this->provider()->getData()['summary'];

        $this->assertSame(0.0, $summary['avg_order_value']);
        $this->assertSame(0.0, $summary['revenue']);
        $this->assertSame(0, $summary['orders']);
    }

    /**
     * A chart joining only the days that sold draws a straight line across the quiet ones.
     */
    public function testEveryDayOfBothWindowsIsAPointEvenWithNoOrders(): void
    {
        $data = $this->provider([$this->day('2026-08-10', 150.0, 2)])->getData(periodDays: 7);

        $this->assertCount(7, $data['trend']);
        $this->assertCount(7, $data['previous_trend']);
        $this->assertSame('2026-08-08', $data['trend'][0]['date'], 'The window starts 6 days before today.');
        $this->assertSame('2026-08-01', $data['previous_trend'][0]['date']);
        $this->assertSame('2026-08-07', $data['previous_trend'][6]['date']);
        $this->assertSame(
            ['date' => '2026-08-10', 'label' => 'Aug 10', 'revenue' => 150.0, 'orders' => 2, 'avg_order_value' => 75.0],
            $data['trend'][2]
        );
        $this->assertSame(
            ['date' => '2026-08-09', 'label' => 'Aug 9', 'revenue' => 0.0, 'orders' => 0, 'avg_order_value' => 0.0],
            $data['trend'][1],
            'A quiet day is a zero, not a gap.'
        );
    }

    /**
     * The query has no upper bound, so a clock-skewed order dated tomorrow is reachable.
     */
    public function testAnOrderAfterTodayReachesNeitherTheTrendNorTheTotals(): void
    {
        $data = $this->provider([$this->day('2026-08-20', 100.0, 1)])->getData();

        $this->assertSame(0.0, $data['summary']['revenue']);
        $this->assertSame(0.0, array_sum(array_column($data['trend'], 'revenue')));
    }

    public function testCancelledOrdersAreLeftOutAndTheStoreIsFiltered(): void
    {
        $this->provider()->getData(30, 2);

        $this->assertCount(1, $this->queries);
        $this->assertStringContainsString("o.state <> 'canceled'", $this->queries[0]);
        $this->assertStringContainsString('o.store_id IN (2)', $this->queries[0]);
    }

    #[DataProvider('currencies')]
    public function testTheBaseCurrencyIsReportedWithAFallback(?string $configured, string $expected): void
    {
        $this->assertSame($expected, $this->provider(currency: $configured)->getData()['currency_code']);
    }

    /**
     * @return array<string, array{string|null, string}>
     */
    public static function currencies(): array
    {
        return [
            'configured' => ['EUR', 'EUR'],
            'unset' => [null, 'USD'],
            'empty' => ['', 'USD'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function day(string $day, float $revenue, int $orders): array
    {
        return ['day' => $day, 'revenue' => (string) $revenue, 'orders' => (string) $orders];
    }

    /**
     * @param list<array<string, string>> $rows
     * @param string|null $currency
     * @return SalesOverviewProvider
     */
    private function provider(array $rows = [], ?string $currency = 'USD'): SalesOverviewProvider
    {
        $database = $this->database($rows);

        return new SalesOverviewProvider(
            $database,
            $this->storeScope(),
            $this->orderStatePolicy(),
            $this->periodResolver(),
            $this->moneyFormatter($currency),
            $this->dailyFigures($database)
        );
    }
}
