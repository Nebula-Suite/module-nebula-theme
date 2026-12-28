<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard\Service;

use Magento\Framework\DB\Select;
use Nebula\Theme\Model\Dashboard\Service\StoreScope;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StoreScopeTest extends TestCase
{
    /**
     * @return array<string, array{int|string, int|null}>
     */
    public static function storeIds(): array
    {
        return [
            'every store view' => ['', null],
            'admin store' => [0, null],
            'admin store as string' => ['0', null],
            'a store view' => [2, 2],
            'a store view as string' => ['3', 3],
        ];
    }

    #[DataProvider('storeIds')]
    public function testOnlyARealStoreViewBecomesAFilter(int|string $storeId, ?int $expected): void
    {
        $this->assertSame($expected, (new StoreScope())->storeId($storeId));
    }

    public function testASelectIsFilteredOnTheGivenColumnOnlyWhenScoped(): void
    {
        $select = $this->createMock(Select::class);
        $select->expects($this->once())->method('where')->with('o.store_id = ?', 2);

        $scope = new StoreScope();
        $scope->filterSelect($select, 'o.store_id', 2);
        $scope->filterSelect($select, 'o.store_id', '');
        $scope->filterSelect($select, 'o.store_id', 0);
    }
}
