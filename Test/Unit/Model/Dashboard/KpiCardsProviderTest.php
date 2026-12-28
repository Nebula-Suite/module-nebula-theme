<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard;

use Magento\Framework\DataObject;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Sales\Model\ResourceModel\Order\Collection;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\Dashboard\KpiCardsProvider;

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
 *
 * The window is inclusive of today: `-($days - 1)` from the start of today is thirty days when the
 * merchant asked for thirty.
 */
class KpiCardsProviderTest extends TestCase
{
    use WidgetDataServices;

    /** @var list<array<string, mixed>> */
    private array $queries = [];

    /** Fixed "now" for every case below: a Friday, midday UTC. */
    private const NOW = '2026-08-14 12:00:00';

    /** @var list<string> */
    private array $windowBoundaries = [];

    public function testTheSalesMetricIsLifetimeOnly(): void
    {
        $data = $this->provider(orders: [
            $this->order(200.0, tax: 20.0, shipping: 10.0, qty: 4.0),
            $this->order(100.0, tax: 10.0, shipping: 5.0, qty: 2.0),
        ])->getData(KpiCardsProvider::METRIC_SALES);

        $this->assertSame('sales', $data['metric']);
        $this->assertSame(300.0, $data['sales_cards']['lifetime_sales'], 'Lifetime counts every order.');
        $this->assertArrayNotHasKey('totals_cards', $data);
        $this->assertCount(1, $this->queries, 'Only the chosen metric is queried.');
    }

    public function testTheTotalsMetricIsTheWindowOnly(): void
    {
        $data = $this->provider(orders: [
            $this->order(100.0, tax: 10.0, shipping: 5.0, qty: 2.0),
        ])->getData(KpiCardsProvider::METRIC_TOTALS);

        $this->assertSame('totals', $data['metric']);
        $this->assertSame(100.0, $data['totals_cards']['revenue']);
        $this->assertSame(10.0, $data['totals_cards']['tax']);
        $this->assertSame(5.0, $data['totals_cards']['shipping']);
        $this->assertSame(2, $data['totals_cards']['quantity']);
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
     * The lifetime query carries no date bound at all. One added by accident would turn "lifetime
     * sales" into a rolling figure, and it would still look like a plausible number.
     */
    public function testTheLifetimeQueryIsNotDateBounded(): void
    {
        $this->provider()->getData(KpiCardsProvider::METRIC_SALES);
        $this->provider()->getData(KpiCardsProvider::METRIC_TOTALS);

        $this->assertArrayNotHasKey('created_at', $this->queries[0], 'Sales is lifetime.');
        $this->assertArrayHasKey('created_at', $this->queries[1], 'Totals is the window.');
    }

    public function testCancelledOrdersAreExcludedFromBothMetrics(): void
    {
        $this->provider()->getData(KpiCardsProvider::METRIC_SALES);
        $this->provider()->getData(KpiCardsProvider::METRIC_TOTALS);

        foreach ($this->queries as $index => $query) {
            $this->assertSame(
                ['neq' => 'canceled'],
                $query['state'] ?? null,
                sprintf('Query %d counts cancelled orders.', $index)
            );
        }
    }

    /**
     * The window starts at the beginning of the day 29 days ago, so "30 days" is 30 days including
     * today. Off by one here is a whole extra day of sales inside a figure labelled "last 30 days".
     */
    public function testTheWindowIncludesTodaySoThirtyDaysMeansThirty(): void
    {
        $this->provider()->getData(KpiCardsProvider::METRIC_TOTALS, 30);

        $this->assertSame(['2026-07-16 00:00:00'], $this->windowBoundaries, 'One boundary, the window start.');
    }

    /**
     * And the same arithmetic at the shortest window the type allows.
     */
    public function testASingleDayWindowStartsThisMorning(): void
    {
        $this->provider()->getData(KpiCardsProvider::METRIC_TOTALS, 1);

        $this->assertSame(['2026-08-14 00:00:00'], $this->windowBoundaries);
    }

    /**
     * The average is the one derived figure on the widget, and its denominator is a count that is
     * zero on any store that has not sold anything yet.
     */
    public function testTheAverageOrderValueIsLifetimeRevenueOverLifetimeOrders(): void
    {
        $data = $this->provider(
            orders: [$this->order(100.0), $this->order(50.0), $this->order(25.0)]
        )->getData(KpiCardsProvider::METRIC_SALES);

        $this->assertSame(58.33, $data['sales_cards']['average_order'], 'Rounded to two places.');
    }

    public function testAStoreWithNoOrdersDoesNotDivideByZero(): void
    {
        $data = $this->provider()->getData(KpiCardsProvider::METRIC_SALES);

        $this->assertSame(0.0, $data['sales_cards']['average_order']);
        $this->assertSame(0.0, $data['sales_cards']['lifetime_sales']);
        $this->assertSame(0, $this->provider()->getData(KpiCardsProvider::METRIC_TOTALS)['totals_cards']['quantity']);
    }

    /**
     * Money with no currency beside it is read as whatever the reader expects, which on a
     * multi-currency store is the wrong number by a factor nobody notices.
     *
     * @param string|null $configured
     */
    #[DataProvider('currencyProvider')]
    public function testTheBaseCurrencyIsReportedWithAFallback(?string $configured, string $expected): void
    {
        $this->assertSame($expected, $this->provider(currency: $configured)->getData()['currency_code']);
    }

    /**
     * @return array<string, array{0: string|null, 1: string}>
     */
    public static function currencyProvider(): array
    {
        return [
            'configured' => ['EUR', 'EUR'],
            'unset' => [null, 'USD'],
            'empty' => ['', 'USD'],
        ];
    }

    /**
     * Quantity is summed as a float, because a configurable or a weighted product can be ordered
     * fractionally, and reported as an integer because the card renders a count.
     */
    public function testFractionalQuantitiesAreSummedThenRounded(): void
    {
        $data = $this->provider(orders: [
            $this->order(10.0, qty: 1.5),
            $this->order(10.0, qty: 1.2),
        ])->getData(KpiCardsProvider::METRIC_TOTALS);

        $this->assertSame(
            3,
            $data['totals_cards']['quantity'],
            '2.7 rounds to 3. A cast alone would truncate it to 2 and under-report every fractional line.'
        );
    }

    private function order(
        float $grandTotal,
        float $tax = 0.0,
        float $shipping = 0.0,
        float $qty = 0.0
    ): DataObject {
        return new DataObject([
            'base_grand_total' => $grandTotal,
            'base_tax_amount' => $tax,
            'base_shipping_amount' => $shipping,
            'total_qty_ordered' => $qty,
        ]);
    }

    /**
     * The scope reaches the query for **both** metrics. Lifetime and window are separate
     * collections, and a filter on one only gives two KPI widgets on one dashboard disagreeing about
     * what they count.
     */
    public function testAStoreScopedWidgetFiltersBothMetricsOnThatStore(): void
    {
        $this->provider()->getData(KpiCardsProvider::METRIC_SALES, 30, 2);
        $this->provider()->getData(KpiCardsProvider::METRIC_TOTALS, 30, 2);

        self::assertNotSame([], $this->queries, 'no query was recorded, so this asserts nothing');

        foreach ($this->queries as $index => $query) {
            self::assertArrayHasKey('store_id', $query, "collection $index carries no store filter");
            self::assertSame([2], $query['store_id'], "collection $index filtered on the wrong store");
        }
    }

    /**
     * Empty is every store view — the value every existing widget instance holds — so it must add no
     * filter at all rather than one that happens to match everything.
     */
    public function testAnUnscopedWidgetAddsNoStoreFilter(): void
    {
        $this->provider()->getData(KpiCardsProvider::METRIC_SALES, 30, '');
        $this->provider()->getData(KpiCardsProvider::METRIC_TOTALS, 30, '');

        self::assertNotSame([], $this->queries);

        foreach ($this->queries as $query) {
            self::assertArrayNotHasKey('store_id', $query);
        }
    }

    /**
     * 0 is the admin store, which has no orders. A caller may refuse it already; this is the second
     * line, so a value that arrived another way cannot render an empty card that looks like a broken one.
     */
    public function testStoreZeroAddsNoFilterRatherThanFilteringOnTheAdminStore(): void
    {
        $this->provider()->getData(KpiCardsProvider::METRIC_SALES, 30, 0);
        $this->provider()->getData(KpiCardsProvider::METRIC_TOTALS, 30, 0);

        foreach ($this->queries as $query) {
            self::assertArrayNotHasKey('store_id', $query);
        }
    }

    /**
     * A provider whose every collection returns the given orders.
     *
     * @param list<DataObject> $orders
     * @param string|null $currency
     * @return KpiCardsProvider
     */
    private function provider(array $orders = [], ?string $currency = 'USD'): KpiCardsProvider
    {

        $factory = $this->createStub(OrderCollectionFactory::class);
        $factory->method('create')->willReturnCallback(
            function () use ($orders): Collection {
                $query = [];
                $rows = $orders;

                $collection = $this->createStub(Collection::class);
                $collection->method('addFieldToFilter')->willReturnCallback(
                    function (string $field, mixed $condition) use (&$query, $collection): Collection {
                        // Merged rather than overwritten: a window carries two conditions on
                        // created_at, and a recorder that kept only the last would hide the one
                        // that closes it.
                        $query[$field] = array_merge($query[$field] ?? [], (array) $condition);

                        return $collection;
                    }
                );
                $collection->method('getIterator')->willReturnCallback(
                    function () use (&$query, $rows): \ArrayIterator {
                        // Recorded on iteration, when every filter has been applied.
                        $this->queries[] = $query;

                        return new \ArrayIterator($rows);
                    }
                );

                return $collection;
            }
        );

        return new KpiCardsProvider(
            $factory,
            $this->storeScope(),
            $this->orderStatePolicy(),
            $this->periodResolver($this->timezone()),
            $this->moneyFormatter($currency)
        );
    }

    private function timezone(): TimezoneInterface
    {
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('date')->willReturnCallback(
            static fn (): \DateTime => new \DateTime(self::NOW, new \DateTimeZone('UTC'))
        );
        // The window start is asserted as the date the provider derived, rather than as the
        // modifier it applied: the date is the thing the query is actually bounded by.
        $timezone->method('convertConfigTimeToUtc')->willReturnCallback(
            function (string $date): string {
                $this->windowBoundaries[] = $date;

                return $date;
            }
        );

        return $timezone;
    }
}
