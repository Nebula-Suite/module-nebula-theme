<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard;

use Nebula\Theme\Model\Dashboard\SalesByStoreProvider;
use PHPUnit\Framework\TestCase;

class SalesByStoreProviderTest extends TestCase
{
    use WidgetDataServices;

    public function testStoreViewsAreListedByRevenueWithTheirShare(): void
    {
        $data = $this->provider([
            ['store_id' => '1', 'revenue' => '25.004', 'orders' => '1'],
            ['store_id' => '2', 'revenue' => '75.0', 'orders' => '3'],
        ])->getData();

        $this->assertSame(100.0, $data['total_revenue']);
        $this->assertSame(
            [
                ['store_id' => 2, 'name' => 'Store 2', 'revenue' => 75.0, 'orders' => 3, 'share_pct' => 75.0],
                ['store_id' => 1, 'name' => 'Store 1', 'revenue' => 25.0, 'orders' => 1, 'share_pct' => 25.0],
                ['store_id' => 3, 'name' => 'Store 3', 'revenue' => 0.0, 'orders' => 0, 'share_pct' => 0.0],
            ],
            $data['rows']
        );
    }

    public function testAnInactiveStoreViewIsListedOnlyWhenItSold(): void
    {
        $this->inactiveStores = [2, 3];

        $data = $this->provider([['store_id' => '3', 'revenue' => '10', 'orders' => '1']])->getData();

        $this->assertSame([3, 1], array_column($data['rows'], 'store_id'));
    }

    /**
     * Without this row the list would not add up to the total.
     */
    public function testOrdersOfDeletedStoreViewsGetTheirOwnRow(): void
    {
        $data = $this->provider([['store_id' => '0', 'revenue' => '10', 'orders' => '1']])->getData();

        $this->assertNull($data['rows'][0]['store_id']);
        $this->assertSame(10.0, $data['rows'][0]['revenue']);
        $this->assertSame(10.0, $data['total_revenue']);
    }

    public function testAScopeListsOnlyItsStoreViews(): void
    {
        $data = $this->provider()->getData(30, [1, 3]);

        $this->assertStringContainsString('o.store_id IN (1, 3)', $this->queries[0]);
        $this->assertSame([1, 3], array_column($data['rows'], 'store_id'));
    }

    public function testCancelledOrdersAndOrdersBeforeThePeriodAreLeftOut(): void
    {
        $this->provider()->getData(30);

        $this->assertStringContainsString("o.state <> 'canceled'", $this->queries[0]);
        $this->assertStringContainsString("o.created_at >= '2026-07-16 00:00:00'", $this->queries[0]);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return SalesByStoreProvider
     */
    private function provider(array $rows = []): SalesByStoreProvider
    {
        return new SalesByStoreProvider(
            $this->database($rows),
            $this->storeManager(),
            $this->storeScope(),
            $this->orderStatePolicy(),
            $this->periodResolver(),
            $this->moneyFormatter()
        );
    }
}
