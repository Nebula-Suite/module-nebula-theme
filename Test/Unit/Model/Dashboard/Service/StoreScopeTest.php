<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard\Service;

use Magento\Framework\DB\Select;
use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Theme\Test\Unit\Model\Dashboard\WidgetDataServices;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StoreScopeTest extends TestCase
{
    use WidgetDataServices;

    /**
     * @return array<string, array{mixed, list<int>|null}>
     */
    public static function scopes(): array
    {
        return [
            'null' => [null, null],
            'every store view' => ['', null],
            'admin store' => [0, null],
            'admin store as string' => ['0', null],
            'a store view' => [2, [2]],
            'a store view as string' => ['3', [3]],
            'a list, without repeats' => [[1, '3', 1], [1, 3]],
            'a website without store views' => [[], []],
        ];
    }

    /**
     * @param list<int>|null $expected
     */
    #[DataProvider('scopes')]
    public function testAScopeBecomesStoreViewIds(int|string|array|null $scope, ?array $expected): void
    {
        $this->assertSame($expected, $this->storeScope()->storeIds($scope));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidScopes(): array
    {
        return [
            'unknown' => [99],
            'negative' => [-1],
            'starts with a number' => ['2abc'],
            'text' => ['abc'],
            'one unknown in a list' => [[1, 99]],
            'the admin store in a list' => [[0, 1]],
        ];
    }

    /**
     * Showing every store view for an id that does not exist would pass off the wrong figures.
     */
    #[DataProvider('invalidScopes')]
    public function testAnInvalidStoreIdIsRefused(int|string|array $scope): void
    {
        $this->expectException(NoSuchEntityException::class);

        $this->storeScope()->storeIds($scope);
    }

    public function testASelectIsFilteredOnTheGivenColumnOnlyWhenScoped(): void
    {
        $select = $this->createMock(Select::class);
        $select->expects($this->once())->method('where')->with('o.store_id IN (?)', [2]);

        $this->storeScope()->filterSelect($select, 'o.store_id', 2);
        $this->storeScope()->filterSelect($select, 'o.store_id', '');
        $this->storeScope()->filterSelect($select, 'o.store_id', 0);
    }

    public function testAnEmptyListMatchesNothingRatherThanEverything(): void
    {
        $select = $this->createMock(Select::class);
        $select->expects($this->once())->method('where')->with('o.store_id IN (?)', [-1]);

        $this->storeScope()->filterSelect($select, 'o.store_id', []);
    }
}
