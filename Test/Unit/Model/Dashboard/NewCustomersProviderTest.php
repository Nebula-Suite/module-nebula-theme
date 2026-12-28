<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\Dashboard\NewCustomersProvider;

/**
 * The period-on-period delta, and the case where there is no such thing.
 */
class NewCustomersProviderTest extends TestCase
{
    use WidgetDataServices;

    public function testTheDeltaComparesThePeriodWithTheOneBeforeIt(): void
    {
        // Two queries: this period, then the previous one.
        $data = $this->provider([40, 20])->getData(30);

        $this->assertSame('40', $data['value']);
        $this->assertSame(100.0, $data['delta_pct']);
    }

    public function testADropIsANegativeDelta(): void
    {
        $this->assertSame(-50.0, $this->provider([10, 20])->getData(30)['delta_pct']);
    }

    /**
     * Growth from nothing is not a percentage. "+100%" would be a made-up number, and the renderer
     * treats null as "no delta to show" rather than as zero.
     */
    public function testAPreviousPeriodOfZeroHasNoPercentage(): void
    {
        $this->assertNull($this->provider([5, 0])->getData(30)['delta_pct']);
    }

    public function testBothPeriodsEmptyIsStillNoPercentageRatherThanZero(): void
    {
        $data = $this->provider([0, 0])->getData(30);

        $this->assertSame('0', $data['value']);
        $this->assertNull($data['delta_pct']);
    }

    /**
     * @param list<int> $counts
     */
    /**
     * The scope reaches the query. This provider is the one that does not use a collection, so it is
     * the one where a filter is most easily forgotten — `addFieldToFilter` has no equivalent here and
     * the store clause has to be written by hand.
     */
    public function testAStoreScopedWidgetFiltersOnThatStore(): void
    {
        $this->provider([3, 1])->getData(30, 2);

        self::assertNotSame([], $this->wheres, 'no where clause recorded, so this asserts nothing');
        self::assertContains('c.store_id = ?', $this->wheres);
    }

    /**
     * Empty is every store view, and is what every existing widget instance holds.
     */
    public function testAnUnscopedWidgetAddsNoStoreClause(): void
    {
        $this->provider([3, 1])->getData(30, '');

        self::assertNotSame([], $this->wheres);
        self::assertNotContains('c.store_id = ?', $this->wheres);
    }

    /**
     * 0 is the admin store. Customers created there are real, but they are not "new customers in the
     * German store", and scoping to 0 would answer a question nobody asked.
     */
    public function testStoreZeroAddsNoClauseRatherThanCountingTheAdminStore(): void
    {
        $this->provider([3, 1])->getData(30, 0);

        self::assertNotContains('c.store_id = ?', $this->wheres);
    }

    /** @var list<string> every `where` condition the provider applied, in order */
    private array $wheres = [];

    private function provider(array $counts): NewCustomersProvider
    {
        $this->wheres = [];

        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        // Recorded rather than merely returned: this provider builds a raw select instead of a
        // collection, so a `where` is the only place a store filter can show up.
        $select->method('where')->willReturnCallback(
            function (string $condition) use (&$select): Select {
                $this->wheres[] = $condition;

                return $select;
            }
        );

        $remaining = $counts;
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturnCallback(
            static function () use (&$remaining): string {
                return (string) (array_shift($remaining) ?? 0);
            }
        );

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturn('customer_entity');

        return new NewCustomersProvider($resource, $this->storeScope(), $this->periodResolver());
    }
}
