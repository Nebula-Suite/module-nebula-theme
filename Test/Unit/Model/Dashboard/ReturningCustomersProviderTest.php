<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard;

use Nebula\Theme\Model\Dashboard\ReturningCustomersProvider;
use PHPUnit\Framework\TestCase;

class ReturningCustomersProviderTest extends TestCase
{
    use WidgetDataServices;

    public function testTheRateIsTheShareOfOrdersFromReturningBuyers(): void
    {
        $data = $this->provider([
            ['day' => '2026-08-14', 'orders' => '6', 'returning_orders' => '3'],
            ['day' => '2026-08-10', 'orders' => '2', 'returning_orders' => '0'],
            ['day' => '2026-07-01', 'orders' => '4', 'returning_orders' => '1'],
        ])->getData();

        $this->assertSame(
            [
                'rate_pct' => 37.5,
                'orders' => 8,
                'returning_orders' => 3,
                'previous_rate_pct' => 25.0,
                'previous_orders' => 4,
                'previous_returning_orders' => 1,
                'delta_points' => 12.5,
            ],
            $data['summary']
        );
        $this->assertSame(50.0, $data['trend'][29]['rate_pct']);
    }

    /**
     * There is no share of nothing, and 0% would read as "nobody came back".
     */
    public function testWithoutOrdersThereIsNoRate(): void
    {
        $data = $this->provider([['day' => '2026-08-14', 'orders' => '1', 'returning_orders' => '1']])->getData();

        $this->assertSame(100.0, $data['summary']['rate_pct']);
        $this->assertNull($data['summary']['previous_rate_pct']);
        $this->assertNull($data['summary']['delta_points']);
        $this->assertNull($data['trend'][0]['rate_pct']);
    }

    /**
     * Guests have no account, so the email address has to count too. Orders without an address must
     * not become one buyer who returns all the time.
     */
    public function testAnEarlierOrderCountsByAccountOrByEmail(): void
    {
        $this->provider()->getData();

        $this->assertStringContainsString('by_email.first_at < o.created_at OR EXISTS (', $this->queries[0]);
        $this->assertStringContainsString('(e.customer_id = o.customer_id) AND (e.created_at < o.created_at)', $this->queries[0]);
        $this->assertStringContainsString('(LENGTH(f.customer_email) > 0)', $this->queries[0]);
    }

    public function testCancelledOrdersNeitherCountNorMakeABuyerReturning(): void
    {
        $this->provider()->getData();

        foreach (['o', 'f', 'e'] as $alias) {
            $this->assertStringContainsString($alias . ".state <> 'canceled'", $this->queries[0]);
        }
    }

    /**
     * A buyer who moved from one store view to another did order before.
     */
    public function testTheStoreFilterCoversTheOrdersButNotTheEarlierOnes(): void
    {
        $this->provider()->getData(30, 2);

        $this->assertStringContainsString('o.store_id IN (2)', $this->queries[0]);
        $this->assertStringNotContainsString('f.store_id', $this->queries[0]);
        $this->assertStringNotContainsString('e.store_id', $this->queries[0]);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return ReturningCustomersProvider
     */
    private function provider(array $rows = []): ReturningCustomersProvider
    {
        $database = $this->database($rows);

        return new ReturningCustomersProvider(
            $database,
            $this->storeScope(),
            $this->orderStatePolicy(),
            $this->periodResolver(),
            $this->dailyFigures($database)
        );
    }
}
