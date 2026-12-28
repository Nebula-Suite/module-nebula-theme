<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard;

use Magento\Framework\DataObject;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Sales\Model\ResourceModel\Order\Collection;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\Dashboard\SalesOverviewProvider;

/**
 * The largest tile on the dashboard: a revenue trend, a headline figure and a percentage against
 * the previous period of the same length. Four queries run per request and the arithmetic that
 * decides their boundaries is entirely in PHP.
 *
 * The percentage is the part read hardest and checked least. "Revenue is up 12%" is a claim about
 * two windows being the same length and adjacent, and both properties are one `modify()` away from
 * being false. A previous window an hour short, or overlapping the current one, produces a
 * plausible number rather than an obvious fault, so the boundaries are asserted here as dates
 * rather than inferred from the totals.
 *
 * The trend is zero-filled from the window rather than from the rows, which is what makes a day
 * with no orders a gap in the line instead of a missing point that the chart draws straight
 * through.
 */
class SalesOverviewProviderTest extends TestCase
{
    use WidgetDataServices;

    /** Fixed "now" for every case below: a Friday, midday UTC. */
    private const NOW = '2026-08-14 12:00:00';

    /** @var list<string> */
    private array $windowBoundaries = [];

    /** @var list<array<string, mixed>> */
    private array $queries = [];

    /**
     * The three windows, as dates. Read in order: the current window starts 29 days before today
     * (30 days inclusive of today), the previous window is the 30 days immediately before it, and
     * today is today. The trend reuses the current period.
     */
    public function testTheWindowBoundaries(): void
    {
        $this->provider()->getData(periodDays: 30);

        $this->assertSame(
            [
                '2026-07-16 00:00:00',
                '2026-06-16 00:00:00',
                '2026-08-14 00:00:00',
            ],
            $this->windowBoundaries
        );
    }

    /**
     * The two compared windows are the same length and do not overlap: the previous one ends
     * exactly where the current one begins. An overlap counts the same orders in both halves of a
     * percentage.
     */
    public function testThePreviousWindowIsTheSameLengthAndEndsWhereTheCurrentOneBegins(): void
    {
        $this->provider()->getData(periodDays: 30);

        $current = $this->queries[0]['created_at'];
        $previous = $this->queries[1]['created_at'];

        $this->assertSame(['gteq' => '2026-07-16 00:00:00'], $current);
        $this->assertSame('2026-07-16 00:00:00', $previous['lt'], 'The previous window ends where this one starts.');

        $length = (new \DateTime($previous['lt']))->diff(new \DateTime($previous['gteq']))->days;
        $this->assertSame(30, $length, 'Both windows are 30 days.');
    }

    public function testCancelledOrdersAreExcludedFromEveryQuery(): void
    {
        $this->provider()->getData();

        $this->assertCount(4, $this->queries);
        foreach ($this->queries as $index => $query) {
            $this->assertSame(
                ['neq' => 'canceled'],
                $query['state'] ?? null,
                sprintf('Query %d counts cancelled orders.', $index)
            );
        }
    }

    public function testTheHeadlineFiguresComeFromTheCurrentWindow(): void
    {
        $data = $this->provider(
            current: [$this->order(100.0), $this->order(50.0)],
            previous: [$this->order(999.0)],
            today: [$this->order(25.0)]
        )->getData();

        $this->assertSame(150.0, $data['summary']['revenue']);
        $this->assertSame(2, $data['summary']['orders']);
        $this->assertSame(75.0, $data['summary']['avg_order_value']);
        $this->assertSame(1, $data['summary']['today_orders'], 'Today is its own query, not a slice.');
    }

    /**
     * @param list<float> $current
     * @param list<float> $previous
     */
    #[DataProvider('deltaProvider')]
    public function testTheRevenueDeltaAgainstThePreviousWindow(
        array $current,
        array $previous,
        float $expected
    ): void {
        $data = $this->provider(
            current: array_map(fn (float $t): DataObject => $this->order($t), $current),
            previous: array_map(fn (float $t): DataObject => $this->order($t), $previous)
        )->getData();

        $this->assertSame($expected, $data['summary']['delta_revenue_pct']);
    }

    /**
     * @return array<string, array{0: list<float>, 1: list<float>, 2: float}>
     */
    public static function deltaProvider(): array
    {
        return [
            'doubled' => [[200.0], [100.0], 100.0],
            'halved' => [[50.0], [100.0], -50.0],
            'flat' => [[100.0], [100.0], 0.0],
            'rounded to one place' => [[133.0], [100.0], 33.0],
            // A first period is the case every store hits once, and 0 to anything is not a
            // percentage. 100% is the convention; the alternative is dividing by zero.
            'from nothing to something is 100%' => [[100.0], [], 100.0],
            'from nothing to nothing is 0%' => [[], [], 0.0],
            'to nothing is -100%' => [[], [100.0], -100.0],
        ];
    }

    public function testTheOrderCountDeltaIsComputedTheSameWay(): void
    {
        $data = $this->provider(
            current: [$this->order(1.0), $this->order(1.0), $this->order(1.0)],
            previous: [$this->order(1.0), $this->order(1.0)]
        )->getData();

        $this->assertSame(50.0, $data['summary']['delta_orders_pct']);
    }

    public function testAStoreWithNoOrdersDoesNotDivideByZero(): void
    {
        $data = $this->provider()->getData();

        $this->assertSame(0.0, $data['summary']['avg_order_value']);
        $this->assertSame(0.0, $data['summary']['revenue']);
        $this->assertSame(0, $data['summary']['orders']);
    }

    /**
     * The trend is built from the window and then filled, so every day is present whether or not it
     * sold anything. A trend built from the rows alone would omit quiet days, and a chart joining
     * the remaining points draws a straight line across them.
     */
    public function testEveryDayOfTheWindowIsAPointEvenWithNoOrders(): void
    {
        $trend = $this->provider(trend: [
            $this->order(100.0, createdAt: '2026-08-10 08:00:00'),
            $this->order(50.0, createdAt: '2026-08-10 20:00:00'),
        ])->getData(periodDays: 7)['trend'];

        $this->assertCount(7, $trend);
        $this->assertSame('2026-08-08', $trend[0]['date'], 'The window starts 6 days before today.');
        $this->assertSame('2026-08-14', $trend[6]['date'], 'And ends today.');

        $tenth = array_values(array_filter($trend, static fn (array $r): bool => $r['date'] === '2026-08-10'))[0];
        $this->assertSame(150.0, $tenth['revenue'], 'Both orders land in the same day.');
        $this->assertSame(2, $tenth['orders']);

        $ninth = array_values(array_filter($trend, static fn (array $r): bool => $r['date'] === '2026-08-09'))[0];
        $this->assertSame(0.0, $ninth['revenue'], 'A quiet day is a zero, not a gap.');
        $this->assertSame(0, $ninth['orders']);
    }

    public function testEachTrendPointCarriesAShortLabelForTheChartAxis(): void
    {
        $trend = $this->provider()->getData(periodDays: 7)['trend'];

        $this->assertSame('Aug 8', $trend[0]['label']);
        $this->assertSame('Aug 14', $trend[6]['label']);
    }

    /**
     * An order outside the window is dropped rather than folded into the nearest bucket. The trend
     * query is bounded below but not above, so an order timestamped in the future is reachable, and
     * a clock-skewed one would otherwise be added to whichever day the map happened to key.
     *
     * @param string $createdAt
     */
    #[DataProvider('outsideTheWindowProvider')]
    public function testAnOrderOutsideTheWindowIsNotBucketed(string $createdAt): void
    {
        $trend = $this->provider(trend: [$this->order(100.0, createdAt: $createdAt)])
            ->getData(periodDays: 7)['trend'];

        $this->assertSame(
            0.0,
            array_sum(array_column($trend, 'revenue')),
            'Nothing outside the window may reach a bucket.'
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function outsideTheWindowProvider(): array
    {
        return [
            'before the window' => ['2026-07-01 10:00:00'],
            'after today' => ['2026-08-20 10:00:00'],
            'no timestamp at all' => [''],
            'an unparseable timestamp' => ['2026-13-45 99:99:99'],
        ];
    }

    /**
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

    private function order(float $grandTotal, string $createdAt = self::NOW): DataObject
    {
        return new DataObject(['base_grand_total' => $grandTotal, 'created_at' => $createdAt]);
    }

    /**
     * @param list<DataObject> $current
     * @param list<DataObject> $previous
     * @param list<DataObject> $today
     * @param list<DataObject> $trend
     */
    private function provider(
        array $current = [],
        array $previous = [],
        array $today = [],
        array $trend = [],
        ?string $currency = 'USD'
    ): SalesOverviewProvider {
        // The four collections are created in this order: current window, previous window, today,
        // then the trend. Asserted as four in testCancelledOrdersAreExcludedFromEveryQuery.
        $resultSets = [$current, $previous, $today, $trend];

        $factory = $this->createStub(OrderCollectionFactory::class);
        $factory->method('create')->willReturnCallback(
            function () use (&$resultSets): Collection {
                $query = [];
                $rows = array_shift($resultSets) ?? [];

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

        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('date')->willReturnCallback(
            static fn (mixed $date = null): \DateTime => $date instanceof \DateTime
                ? clone $date
                : new \DateTime(self::NOW, new \DateTimeZone('UTC'))
        );
        $timezone->method('convertConfigTimeToUtc')->willReturnCallback(
            function (string $date): string {
                $this->windowBoundaries[] = $date;

                return $date;
            }
        );

        return new SalesOverviewProvider(
            $factory,
            $this->storeScope(),
            $this->orderStatePolicy(),
            $this->periodResolver($timezone),
            $this->moneyFormatter($currency)
        );
    }
}
