<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel\Dashboard;

use Magento\Backend\Block\Dashboard\Bar;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\BlockInterface;
use Nebula\Theme\ViewModel\Dashboard\LifetimeSales;
use PHPUnit\Framework\TestCase;

class LifetimeSalesTest extends TestCase
{
    private const LIFETIME = ['label' => 'Lifetime Sales', 'value' => '€317,650', 'decimals' => '.45'];
    private const AVERAGE = ['label' => 'Average Order', 'value' => '€98', 'decimals' => '.06'];

    /**
     * @param list<string> $allowed The resources of the role.
     * @param BlockInterface|false $salesBlock
     * @return array<string, mixed>|null
     */
    private function total(array $allowed, BlockInterface|false $salesBlock): ?array
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => in_array($resource, $allowed, true)
        );

        return (new LifetimeSales($authorization))->getTotal($salesBlock);
    }

    /**
     * @param list<array<string, string>> $totals
     * @return Bar
     */
    private function salesBlock(array $totals): Bar
    {
        $block = $this->createStub(Bar::class);
        $block->method('getTotals')->willReturn($totals);

        return $block;
    }

    public function testARoleWithTheSalesRightGetsTheLifetimeFigureOnly(): void
    {
        $this->assertSame(
            self::LIFETIME,
            $this->total(['Magento_Sales::sales'], $this->salesBlock([self::LIFETIME, self::AVERAGE]))
        );
    }

    public function testARoleWithoutTheSalesRightGetsNothing(): void
    {
        $this->assertNull(
            $this->total(
                ['Magento_Backend::dashboard', 'Magento_Customer::customer'],
                $this->salesBlock([self::LIFETIME, self::AVERAGE])
            )
        );
    }

    public function testAMissingOrEmptySalesBlockGivesNothing(): void
    {
        $this->assertNull($this->total(['Magento_Sales::sales'], false));
        $this->assertNull($this->total(['Magento_Sales::sales'], $this->salesBlock([])));
    }
}
