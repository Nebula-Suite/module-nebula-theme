<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard\Service;

use Magento\Framework\App\RequestInterface;
use Magento\Store\Model\Group;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use Nebula\Theme\Model\Dashboard\Service\RequestScope;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RequestScopeTest extends TestCase
{
    /**
     * @param array<string, mixed> $params
     * @return RequestScope
     */
    private function scope(array $params): RequestScope
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(static fn (string $name): mixed => $params[$name] ?? null);

        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStores')->willReturn([1 => $this->store(1), 2 => $this->store(2), 3 => $this->store(1)]);
        $stores->method('getWebsites')->willReturn(array_fill_keys([1, 2], $this->createStub(Website::class)));
        $stores->method('getGroups')->willReturn(array_fill_keys([1, 2, 4], $this->createStub(Group::class)));

        return new RequestScope($request, $stores);
    }

    /**
     * @param int $ownerId The website and the group of the store view.
     * @return Store
     */
    private function store(int $ownerId): Store
    {
        $store = $this->createStub(Store::class);
        $store->method('getWebsiteId')->willReturn($ownerId);
        $store->method('getStoreGroupId')->willReturn($ownerId);

        return $store;
    }

    /**
     * @return array<string, array{mixed, int}>
     */
    public static function periods(): array
    {
        return [
            'absent' => [null, 30],
            'offered' => ['90', 90],
            'not offered' => ['12', 30],
            'not a number' => ['all', 30],
            'an array' => [['90'], 30],
        ];
    }

    #[DataProvider('periods')]
    public function testThePeriodIsOneOfTheOfferedOnes(mixed $param, int $expected): void
    {
        self::assertSame($expected, $this->scope([RequestScope::PARAM_PERIOD => $param])->getPeriodDays());
    }

    /**
     * @return array<string, array{array<string, mixed>, list<int>|null}>
     */
    public static function storeSelections(): array
    {
        return [
            'nothing' => [[], null],
            'every store view' => [['store' => ''], null],
            'store view' => [['store' => '2'], [2]],
            'unknown store view' => [['store' => '9'], null],
            'an array' => [['store' => ['2']], null],
            'website' => [['website' => '1'], [1, 3]],
            'unknown website' => [['website' => '9'], null],
            'store' => [['group' => '2'], [2]],
            'unknown store' => [['group' => '9'], null],
            'store without store views' => [['group' => '4'], []],
            'store view wins over website' => [['store' => '2', 'website' => '1'], [2]],
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @param list<int>|null $expected
     */
    #[DataProvider('storeSelections')]
    public function testTheStoreSelectionBecomesAListOfStoreViews(array $params, ?array $expected): void
    {
        self::assertSame($expected, $this->scope($params)->getStoreIds());
    }
}
