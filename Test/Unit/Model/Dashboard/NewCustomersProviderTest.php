<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard;

use Nebula\Theme\Model\Dashboard\NewCustomersProvider;
use PHPUnit\Framework\TestCase;

/**
 * The period-on-period delta, and the case where there is no such thing.
 */
class NewCustomersProviderTest extends TestCase
{
    use WidgetDataServices;

    public function testTheDeltaComparesThePeriodWithTheOneBeforeIt(): void
    {
        $data = $this->provider(1040, 520)->getData(30);

        $this->assertSame('1,040', $data['value']);
        $this->assertSame(1040, $data['customers']);
        $this->assertSame(520, $data['previous_customers']);
        $this->assertSame(100.0, $data['delta_pct']);
    }

    public function testADropIsANegativeDelta(): void
    {
        $this->assertSame(-50.0, $this->provider(10, 20)->getData(30)['delta_pct']);
    }

    /**
     * Growth from nothing is not a percentage. "+100%" would be a made-up number, and the renderer
     * treats null as "no delta to show" rather than as zero.
     */
    public function testAPreviousPeriodOfZeroHasNoPercentage(): void
    {
        $this->assertNull($this->provider(5, 0)->getData(30)['delta_pct']);
    }

    public function testBothPeriodsEmptyIsStillNoPercentageRatherThanZero(): void
    {
        $data = $this->provider(0, 0)->getData(30);

        $this->assertSame('0', $data['value']);
        $this->assertNull($data['delta_pct']);
    }

    public function testBothPeriodsHaveAPointForEveryDay(): void
    {
        $data = $this->provider(5, 2)->getData(30);

        $this->assertCount(30, $data['trend']);
        $this->assertCount(30, $data['previous_trend']);
        $this->assertSame(['date' => '2026-08-14', 'label' => 'Aug 14', 'customers' => 5], $data['trend'][29]);
        $this->assertSame(0, $data['trend'][0]['customers']);
    }

    public function testAStoreScopedWidgetFiltersOnThatStore(): void
    {
        $this->provider(3, 1)->getData(30, 2);

        $this->assertStringContainsString('c.store_id IN (2)', $this->queries[0]);
    }

    /**
     * 0 is the admin store. Customers created there are real, but they are not "new customers in the
     * German store", and scoping to 0 would answer a question nobody asked.
     */
    public function testAnUnscopedWidgetAndStoreZeroAddNoStoreClause(): void
    {
        foreach ([null, '', 0] as $everyStore) {
            $this->provider(3, 1)->getData(30, $everyStore);

            $this->assertCount(1, $this->queries);
            $this->assertStringNotContainsString('store_id', $this->queries[0]);
        }
    }

    private function provider(int $current, int $previous): NewCustomersProvider
    {
        $database = $this->database([
            ['day' => '2026-08-14', 'customers' => (string) $current],
            ['day' => '2026-07-01', 'customers' => (string) $previous],
        ]);

        return new NewCustomersProvider(
            $database,
            $this->storeScope(),
            $this->periodResolver(),
            $this->dailyFigures($database)
        );
    }
}
