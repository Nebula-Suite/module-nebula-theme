<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard;

use Nebula\Theme\Model\Dashboard\KpiCardsProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The KPI cards, one widget with a metric choice: `sales` reads the lifetime figures, `totals`
 * reads the period ones.
 *
 * The metric picks the query, and that is the thing to hold on to. `sales` runs one unbounded
 * query, `totals` one from the start of the window. Swapping them is a lifetime revenue figure that
 * shows the last thirty days, which on an established store is wrong by an order of magnitude and
 * on a new one is indistinguishable from correct.
 *
 * Cancelled orders are excluded in both, and every figure here is read as fact by whoever glances
 * at the dashboard, so a dropped filter inflates a number nothing downstream re-checks.
 */
class KpiCardsProviderTest extends TestCase
{
    use WidgetDataServices;

    private const ROW = [
        'revenue' => '175.0000',
        'orders' => '3',
        'tax' => '30.004',
        'shipping' => '15.0',
        'quantity' => '2.7000',
    ];

    public function testTheSalesMetricIsLifetimeOnly(): void
    {
        $data = $this->provider(self::ROW)->getData(KpiCardsProvider::METRIC_SALES);

        $this->assertSame('sales', $data['metric']);
        $this->assertSame(['lifetime_sales' => 175.0, 'average_order' => 58.33], $data['sales_cards']);
        $this->assertArrayNotHasKey('totals_cards', $data);
        $this->assertCount(1, $this->queries, 'Only the chosen metric is queried.');
        $this->assertStringNotContainsString('created_at', $this->queries[0], 'Sales is lifetime.');
    }

    /**
     * Quantity is summed as a decimal, because weighted products are ordered in fractions, and a
     * cast alone would truncate 2.7 to 2.
     */
    public function testTheTotalsMetricIsTheWindowOnly(): void
    {
        $data = $this->provider(self::ROW)->getData(KpiCardsProvider::METRIC_TOTALS);

        $this->assertSame('totals', $data['metric']);
        $this->assertSame(
            ['revenue' => 175.0, 'tax' => 30.0, 'shipping' => 15.0, 'quantity' => 3],
            $data['totals_cards']
        );
        $this->assertArrayNotHasKey('sales_cards', $data);
        $this->assertCount(1, $this->queries, 'Only the chosen metric is queried.');
    }

    /**
     * A stored metric the widget no longer offers renders the default cards rather than none.
     */
    public function testAnUnknownMetricFallsBackToSales(): void
    {
        $this->assertSame('sales', $this->provider()->getData('revenue')['metric']);
    }

    /**
     * Today is one of the days. Off by one here is a whole extra day of sales inside a figure
     * labelled "last 30 days".
     */
    #[DataProvider('windows')]
    public function testTheWindowIncludesToday(int $days, string $from): void
    {
        $this->provider()->getData(KpiCardsProvider::METRIC_TOTALS, $days);

        $this->assertStringContainsString("o.created_at >= '" . $from . "'", $this->queries[0]);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function windows(): array
    {
        return [
            'thirty days' => [30, '2026-07-16 00:00:00'],
            'one day' => [1, '2026-08-14 00:00:00'],
        ];
    }

    public function testAStoreWithNoOrdersDoesNotDivideByZero(): void
    {
        $sales = $this->provider()->getData(KpiCardsProvider::METRIC_SALES)['sales_cards'];

        $this->assertSame(['lifetime_sales' => 0.0, 'average_order' => 0.0], $sales);
        $this->assertSame(0, $this->provider()->getData(KpiCardsProvider::METRIC_TOTALS)['totals_cards']['quantity']);
    }

    /**
     * Money with no currency beside it is read as whatever the reader expects.
     */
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

    #[DataProvider('metrics')]
    public function testEachMetricLeavesOutCancelledOrdersAndFiltersOnTheStore(string $metric): void
    {
        $this->provider()->getData($metric, 30, 2);

        $this->assertStringContainsString("o.state <> 'canceled'", $this->queries[0]);
        $this->assertStringContainsString('o.store_id IN (2)', $this->queries[0]);
    }

    /**
     * '' is what every existing widget instance holds, and 0 is the admin store, which has no orders.
     */
    #[DataProvider('metrics')]
    public function testAnUnscopedWidgetAndStoreZeroAddNoStoreFilter(string $metric): void
    {
        foreach ([null, '', 0] as $everyStore) {
            $this->provider()->getData($metric, 30, $everyStore);

            $this->assertCount(1, $this->queries);
            $this->assertStringNotContainsString('store_id', $this->queries[0]);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function metrics(): array
    {
        return [
            'sales' => [KpiCardsProvider::METRIC_SALES],
            'totals' => [KpiCardsProvider::METRIC_TOTALS],
        ];
    }

    /**
     * @param array<string, string>|null $row Null for a database without orders.
     * @param string|null $currency
     * @return KpiCardsProvider
     */
    private function provider(?array $row = null, ?string $currency = 'USD'): KpiCardsProvider
    {
        return new KpiCardsProvider(
            $this->database($row === null ? [] : [$row]),
            $this->storeScope(),
            $this->orderStatePolicy(),
            $this->periodResolver(),
            $this->moneyFormatter($currency)
        );
    }
}
