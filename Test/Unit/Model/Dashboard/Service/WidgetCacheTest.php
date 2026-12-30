<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard\Service;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Nebula\Theme\Model\Dashboard\Service\FixedScope;
use Nebula\Theme\Model\Dashboard\Service\WidgetCache;
use PHPUnit\Framework\TestCase;

class WidgetCacheTest extends TestCase
{
    private WidgetCache $cache;

    private int $loads = 0;

    protected function setUp(): void
    {
        $entries = [];
        $storage = $this->createStub(CacheInterface::class);
        $storage->method('load')->willReturnCallback(
            static function (string $key) use (&$entries): string|false {
                return $entries[$key] ?? false;
            }
        );
        $storage->method('save')->willReturnCallback(
            static function (string $data, string $key) use (&$entries): bool {
                $entries[$key] = $data;

                return true;
            }
        );
        $this->cache = new WidgetCache($storage, new Json());
    }

    /**
     * @param string $figures
     * @param int $days
     * @param list<int>|null $storeIds
     * @return int How many times the figures were loaded so far.
     */
    private function read(string $figures, int $days, ?array $storeIds): int
    {
        $data = $this->cache->get($figures, new FixedScope($days, $storeIds), fn (): array => ['load' => ++$this->loads]);

        return $data['load'];
    }

    public function testTheSameScopeIsLoadedOnce(): void
    {
        self::assertSame(1, $this->read('sales', 30, [1, 2]));
        self::assertSame(1, $this->read('sales', 30, [2, 1]));
    }

    public function testEveryOtherFigurePeriodOrStoreSelectionHasItsOwnEntry(): void
    {
        $this->read('sales', 30, null);
        $this->read('customers', 30, null);
        $this->read('sales', 7, null);
        $this->read('sales', 30, [1]);
        $this->read('sales', 30, [1, 2]);

        self::assertSame(6, $this->read('sales', 30, []));
        self::assertSame(1, $this->read('sales', 30, null));
    }
}
