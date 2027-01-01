<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Brief;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Nebula\Core\Api\V1\BriefScopeInterface;
use Nebula\Theme\Model\Brief\LowStockProvider;
use PHPUnit\Framework\TestCase;

class LowStockProviderTest extends TestCase
{
    private const CANDIDATES = [
        ['product_id' => '1', 'qty' => '1', 'sku' => 'SLOW'],
        ['product_id' => '2', 'qty' => '3', 'sku' => 'FAST'],
    ];
    private const SOLD = [
        ['product_id' => '2', 'qty' => '60', 'name' => 'Fast seller'],
    ];

    public function testWithTheSalesRightRowsCarryTheSalesRateAndSortByDaysLeft(): void
    {
        $rows = $this->provider(true, 2)->getRows($this->scope());

        self::assertSame(['Fast seller', 'SLOW'], array_column($rows, 'label'));
        self::assertStringContainsString('2 a day', $rows[0]['detail']);
        self::assertSame('no sales this period', $rows[1]['detail']);
    }

    public function testWithoutTheSalesRightNoOrderIsReadAndNoRateIsShown(): void
    {
        $rows = $this->provider(false, 1)->getRows($this->scope());

        self::assertSame(['SLOW', 'FAST'], array_column($rows, 'label'));
        self::assertSame(['1 left', '3 left'], array_column($rows, 'value'));
        self::assertSame([], array_column($rows, 'detail'));
    }

    private function provider(bool $salesRight, int $queries): LowStockProvider
    {
        $select = $this->createMock(Select::class);
        foreach (['from', 'join', 'where', 'order', 'limit', 'group'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->expects(self::exactly($queries))->method('fetchAll')
            ->willReturnOnConsecutiveCalls(self::CANDIDATES, self::SOLD);
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn ($right): bool => $right !== 'Magento_Sales::sales' || $salesRight
        );

        return new LowStockProvider(
            $resource,
            $this->createMock(UrlInterface::class),
            $this->createMock(ScopeConfigInterface::class),
            $authorization
        );
    }

    private function scope(): BriefScopeInterface
    {
        $scope = $this->createMock(BriefScopeInterface::class);
        $scope->method('getStoreIds')->willReturn([1]);
        $scope->method('getPeriodDays')->willReturn(30);
        $scope->method('getPeriodStart')->willReturn(new \DateTimeImmutable('2026-11-30'));
        $scope->method('getPeriodEnd')->willReturn(new \DateTimeImmutable('2026-12-30'));

        return $scope;
    }
}
