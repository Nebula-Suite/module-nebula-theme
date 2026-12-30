<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel\Dashboard;

use Magento\Framework\App\RequestInterface;
use Nebula\Theme\Model\Dashboard\Service\FixedScope;
use Nebula\Theme\ViewModel\Dashboard\ScopeBar;
use PHPUnit\Framework\TestCase;

class ScopeBarTest extends TestCase
{
    /**
     * @param int $days
     * @param array<string, mixed> $params
     * @return ScopeBar
     */
    private function scopeBar(int $days, array $params = []): ScopeBar
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(static fn (string $name): mixed => $params[$name] ?? null);

        return new ScopeBar(new FixedScope($days), $request);
    }

    public function testThePeriodInUseIsSelected(): void
    {
        $selected = array_column($this->scopeBar(90)->getPeriodOptions(), 'selected', 'value');

        self::assertSame([7 => false, 30 => false, 90 => true, 365 => false], $selected);
    }

    public function testPickingAPeriodKeepsTheStoreSelection(): void
    {
        self::assertSame(['website' => 2], $this->scopeBar(30, ['store' => '', 'website' => '2'])->getStoreParams());
        self::assertSame([], $this->scopeBar(30, ['store' => ['2']])->getStoreParams());
    }
}
