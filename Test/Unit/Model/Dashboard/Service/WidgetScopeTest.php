<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard\Service;

use Magento\Framework\DataObject;
use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Theme\Model\Dashboard\Service\FixedScope;
use Nebula\Theme\Model\Dashboard\Service\WidgetScope;
use Nebula\Theme\Test\Unit\Model\Dashboard\WidgetDataServices;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WidgetScopeTest extends TestCase
{
    use WidgetDataServices;

    /**
     * @return array<string, array{array<string, mixed>, int, list<int>|null}>
     */
    public static function blockArguments(): array
    {
        return [
            'none' => [[], 90, [2]],
            'period only' => [['period_days' => '14'], 14, [2]],
            'store views only' => [['store_ids' => ['1', '3']], 90, [1, 3]],
            'one store view' => [['store_ids' => '3'], 90, [3]],
            'null for every store view' => [['store_ids' => null], 90, null],
            'no store views' => [['store_ids' => []], 90, []],
            'period below one day' => [['period_days' => 0], 1, [2]],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @param int $days
     * @param list<int>|null $storeIds
     */
    #[DataProvider('blockArguments')]
    public function testLayoutArgumentsWinOverThePageScope(array $arguments, int $days, ?array $storeIds): void
    {
        $scope = (new WidgetScope(new FixedScope(90, [2]), $this->storeScope()))->forBlock(new DataObject($arguments));

        self::assertSame($days, $scope->getPeriodDays());
        self::assertSame($storeIds, $scope->getStoreIds());
    }

    public function testAnUnknownStoreViewInALayoutFileIsRefused(): void
    {
        $this->expectException(NoSuchEntityException::class);

        (new WidgetScope(new FixedScope(30), $this->storeScope()))->forBlock(new DataObject(['store_ids' => [9]]));
    }
}
