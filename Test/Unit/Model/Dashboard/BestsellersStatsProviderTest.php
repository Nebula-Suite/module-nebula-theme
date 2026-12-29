<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard;

use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\Dashboard\BestsellersStatsProvider;

/**
 * A revenue figure on a dashboard is read as fact and acted on. This widget had no tests, and the
 * three things that would make it lie quietly are all decisions in PHP rather than in the SQL:
 *
 * Cancelled orders are excluded. Nothing downstream re-checks it, so a dropped `state <> canceled`
 * inflates every number on the widget and nothing looks wrong.
 *
 * Configurable parents are excluded (`parent_item_id IS NULL`). A configurable order line stores
 * the same money on the parent and the child, so counting both doubles revenue on exactly the
 * catalogues where it matters most.
 *
 * The window is inclusive of today. `-($days - 1) days` from the start of today is 30 days when the
 * author asked for 30. Off by one here is a whole extra day of sales in a "last 30 days" figure.
 */
class BestsellersStatsProviderTest extends TestCase
{
    use WidgetDataServices;

    public function testCancelledOrdersAndConfigurableParentsAreBothExcluded(): void
    {
        $this->provider()->getData();

        $this->assertStringContainsString("so.state <> 'canceled'", $this->queries[0], 'cancelled orders are counted');
        $this->assertStringContainsString('soi.parent_item_id IS NULL', $this->queries[0], 'configurables double-count');
    }

    /**
     * Both selects, not just the one the rows come from. The summary is the headline figure at the
     * top of the widget and it is built four lines below the row query, which is exactly where a
     * filter goes missing.
     */
    public function testTheSummaryQueryCarriesTheSameFiltersAsTheRowQuery(): void
    {
        $this->provider()->getData();

        $this->assertSame(2, $this->timesFiltered("so.state <> 'canceled'"));
        $this->assertSame(2, $this->timesFiltered('soi.parent_item_id IS NULL'));
        $this->assertSame(2, $this->timesFiltered("so.created_at >= '2026-07-16 00:00:00'"));
    }

    public function testAStoreScopedWidgetFiltersBothQueriesOnThatStore(): void
    {
        $this->provider()->getData(8, 30, 2);

        $this->assertSame(2, $this->timesFiltered('so.store_id IN (2)'), 'rows and summary must agree on scope');
    }

    /**
     * Empty is every store view, and is what every existing widget instance holds; 0 is the admin
     * store, not every store, so neither becomes a filter.
     */
    public function testAnUnscopedWidgetAndStoreZeroAddNoStoreClause(): void
    {
        $this->provider()->getData(8, 30, '');
        $this->assertSame(0, $this->timesFiltered('so.store_id'));

        $this->provider()->getData(8, 30, 0);
        $this->assertSame(0, $this->timesFiltered('so.store_id'));
    }

    public function testTheWindowIncludesTodaySoThirtyDaysMeansThirty(): void
    {
        $this->provider()->getData(periodDays: 30);

        $this->assertSame(2, $this->timesFiltered("so.created_at >= '2026-07-16 00:00:00'"));
    }

    /**
     * An empty base-currency config would render the amounts with no unit at all, which reads as
     * whatever currency the person looking happens to assume.
     */
    public function testAnUnsetBaseCurrencyFallsBackRatherThanRenderingUnlabelledMoney(): void
    {
        $this->assertSame('USD', $this->provider(currency: '')->getData()['currency_code']);
        $this->assertSame('EUR', $this->provider(currency: 'EUR')->getData()['currency_code']);
    }

    /**
     * avg_units_per_order divides by the order count. On a shop with no orders in the window that
     * is a division by zero, and the widget is at its most likely to be opened on a new install.
     */
    public function testAWindowWithNoOrdersDoesNotDivideByZero(): void
    {
        $data = $this->provider(summary: [])->getData();

        $this->assertSame(0.0, $data['summary']['avg_units_per_order']);
        $this->assertSame(0, $data['summary']['total_units']);
    }

    public function testDriverStringsAreNormalisedToTheTypesTheWidgetRenders(): void
    {
        $data = $this->provider(
            rows: [['product_id' => '7', 'qty_ordered' => '3.0', 'revenue' => '19.994', 'order_count' => '2']],
            summary: ['total_units' => '12.4', 'total_revenue' => '99.999', 'orders' => '4'],
        )->getData();

        $this->assertSame(7, $data['rows'][0]['product_id']);
        $this->assertSame(3, $data['rows'][0]['qty_ordered']);
        $this->assertSame(19.99, $data['rows'][0]['revenue']);
        $this->assertSame('', $data['rows'][0]['sku'], 'a missing column is not null');
        $this->assertSame(12, $data['summary']['total_units']);
        $this->assertSame(100.0, $data['summary']['total_revenue']);
        $this->assertSame(3.1, $data['summary']['avg_units_per_order']);
    }

    /**
     * A row total covers the ordered quantity, so half a cancelled row is half its revenue.
     */
    public function testRevenueLeavesOutTheCancelledPartOfARow(): void
    {
        $this->provider()->getData();

        $left = '(soi.qty_ordered - COALESCE(soi.qty_canceled, 0)) / NULLIF(soi.qty_ordered, 0)';
        $this->assertSame(2, $this->timesFiltered($left), 'rows and summary');
    }

    private function timesFiltered(string $needle): int
    {
        return count(array_filter($this->queries, static fn (string $q): bool => str_contains($q, $needle)));
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed> $summary
     */
    private function provider(array $rows = [], ?array $summary = null, string $currency = 'USD'): BestsellersStatsProvider
    {
        return new BestsellersStatsProvider(
            $this->database($rows, [$summary ?? ['total_units' => '0', 'orders' => '0']]),
            $this->storeScope(),
            $this->orderStatePolicy(),
            $this->periodResolver(),
            $this->moneyFormatter($currency)
        );
    }
}
