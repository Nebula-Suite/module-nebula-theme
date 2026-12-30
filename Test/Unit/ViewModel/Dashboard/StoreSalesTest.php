<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel\Dashboard;

use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use Nebula\Theme\Model\Dashboard\SalesByStoreProvider;
use Nebula\Theme\Model\Dashboard\Service\FixedScope;
use Nebula\Theme\ViewModel\Dashboard\StoreSales;
use PHPUnit\Framework\TestCase;

class StoreSalesTest extends TestCase
{
    use SalesWidgetServices;

    private int $websites = 1;

    /**
     * @param array<int, int> $revenue By store view id, 0 for the deleted ones.
     * @return list<array{name: string, amount: string, share: string, width: float}>|null
     */
    private function stores(array $revenue): ?array
    {
        $rows = [];
        foreach ($revenue as $id => $amount) {
            $rows[] = ['store_id' => $id, 'revenue' => (string) $amount, 'orders' => '1'];
        }

        return (new StoreSales(
            $this->widgetScope(),
            $this->figures(),
            new SalesByStoreProvider(
                $this->database($rows),
                $this->storeManager(),
                $this->storeScope(),
                $this->orderStatePolicy(),
                $this->periodResolver(),
                $this->moneyFormatter()
            ),
            $this->namedStores(),
            $this->moneyFormatter(),
            $this->trend()
        ))->getStores(new FixedScope(2));
    }

    /**
     * Every store view of the shop, on the website with the same number or else on the first.
     *
     * @return StoreManagerInterface
     */
    private function namedStores(): StoreManagerInterface
    {
        $websites = $stores = [];
        for ($id = 1; $id <= $this->websites; $id++) {
            $websites[$id] = $this->createStub(Website::class);
            $websites[$id]->method('getName')->willReturn('Website ' . $id);
        }
        foreach (array_keys($this->currencies) as $id) {
            $stores[$id] = $this->createStub(Store::class);
            $stores[$id]->method('getId')->willReturn($id);
            $stores[$id]->method('getName')->willReturn('Store ' . $id);
            $stores[$id]->method('getWebsiteId')->willReturn(isset($websites[$id]) ? $id : 1);
        }
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($stores);
        $storeManager->method('getWebsites')->willReturn($websites);

        return $storeManager;
    }

    public function testEachStoreViewShowsItsShare(): void
    {
        $this->currencies = [1 => 'USD', 2 => 'USD'];

        self::assertSame(
            [
                ['name' => 'Store 2', 'amount' => 'USD 200.00', 'share' => '66.7%', 'width' => 66.7],
                ['name' => 'Deleted store views', 'amount' => 'USD 100.00', 'share' => '33.3%', 'width' => 33.3],
                ['name' => 'Store 1', 'amount' => 'USD 0.00', 'share' => '0%', 'width' => 0.0],
            ],
            $this->stores([2 => 200, 0 => 100])
        );
    }

    public function testMoreThanOneWebsiteGoesInFrontOfTheName(): void
    {
        $this->websites = 2;

        self::assertSame(
            ['Website 2 · Store 2', 'Website 1 · Store 1', 'Website 1 · Store 3'],
            array_column($this->stores([2 => 3, 1 => 2, 3 => 1]) ?? [], 'name')
        );
    }

    public function testALongListEndsWithTheRestInOneRow(): void
    {
        $this->currencies = array_fill(1, 12, 'USD');
        $stores = $this->stores(array_fill(1, 12, 10));

        self::assertNotNull($stores);
        self::assertCount(10, $stores);
        self::assertSame(
            ['name' => '3 other store views', 'amount' => 'USD 30.00', 'share' => '25%', 'width' => 25.0],
            $stores[9]
        );
    }

    public function testOneStoreViewHasNothingToCompare(): void
    {
        $this->currencies = [1 => 'USD'];

        self::assertNull($this->stores([1 => 100]));
    }

    public function testNoSalesIsAnEmptyList(): void
    {
        self::assertSame([], $this->stores([]));
    }

    public function testARoleWithoutTheSalesRightGetsNothing(): void
    {
        $this->maySeeSales = false;
        $this->cached = '{"total_revenue":1,"rows":[{},{}]}';

        self::assertNull($this->stores([1 => 100, 2 => 100]));
        self::assertSame([], $this->queries);
    }
}
