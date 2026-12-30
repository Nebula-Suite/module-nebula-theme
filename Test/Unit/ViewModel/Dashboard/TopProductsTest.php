<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel\Dashboard;

use Nebula\Theme\Model\Dashboard\BestsellersStatsProvider;
use Nebula\Theme\Model\Dashboard\Service\FixedScope;
use Nebula\Theme\ViewModel\Dashboard\TopProducts;
use PHPUnit\Framework\TestCase;

class TopProductsTest extends TestCase
{
    use SalesWidgetServices;

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, string>>|null
     */
    private function products(array $rows): ?array
    {
        return (new TopProducts(
            $this->widgetScope(),
            $this->figures(),
            new BestsellersStatsProvider(
                $this->database($rows),
                $this->storeScope(),
                $this->orderStatePolicy(),
                $this->periodResolver(),
                $this->moneyFormatter()
            ),
            $this->moneyFormatter(),
            $this->trend()
        ))->getProducts(new FixedScope(2));
    }

    public function testAProductShowsWhatItSold(): void
    {
        self::assertSame(
            [[
                'initial' => 'É',
                'name' => 'écharpe',
                'sku' => 'E-1',
                'amount' => 'USD 2,400.00',
                'sold' => '1,200 sold',
            ]],
            $this->products([['name' => 'écharpe', 'sku' => 'E-1', 'qty_ordered' => '1200', 'revenue' => '2400']])
        );
    }

    public function testNoSalesIsAnEmptyList(): void
    {
        self::assertSame([], $this->products([]));
    }

    public function testARoleWithoutTheSalesRightGetsNothing(): void
    {
        $this->maySeeSales = false;
        $this->cached = '{"rows":[]}';

        self::assertNull($this->products([['name' => 'Bag', 'sku' => 'B', 'qty_ordered' => '1', 'revenue' => '1']]));
        self::assertSame([], $this->queries);
    }
}
