<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel\Dashboard;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Nebula\Theme\Model\Dashboard\NewCustomersProvider;
use Nebula\Theme\Model\Dashboard\ReturningCustomersProvider;
use Nebula\Theme\Model\Dashboard\SalesOverviewProvider;
use Nebula\Theme\Model\Dashboard\Service\FixedScope;
use Nebula\Theme\Model\Dashboard\Service\WidgetCache;
use Nebula\Theme\Model\Dashboard\Service\WidgetScope;
use Nebula\Theme\Test\Unit\Model\Dashboard\WidgetDataServices;
use Nebula\Theme\ViewModel\Dashboard\KpiTiles;
use Nebula\Theme\ViewModel\Dashboard\Sparkline;
use Nebula\Theme\ViewModel\Dashboard\Trend;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class KpiTilesTest extends TestCase
{
    use WidgetDataServices;

    /** @var list<string> */
    private array $allowed = [KpiTiles::ACL_SALES, KpiTiles::ACL_CUSTOMERS];

    private ?LoggerInterface $logger = null;

    /**
     * Today is 14 August. The scope is two days, so the period before is 11 and 12 August.
     *
     * @param array<string, list<array<string, mixed>>|\Throwable> $rows Per figure: sales, customers, returning.
     * @param int $days
     * @return KpiTiles
     */
    private function viewModel(array $rows, int $days = 2): KpiTiles
    {
        $database = function (string $figure) use ($rows) {
            $result = $rows[$figure] ?? [];
            if ($result instanceof \Throwable) {
                $broken = $this->createStub(\Magento\Framework\App\ResourceConnection::class);
                $broken->method('getConnection')->willThrowException($result);

                return $broken;
            }

            return $this->database($result);
        };
        $sales = $database('sales');
        $customers = $database('customers');
        $returning = $database('returning');

        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            fn (string $resource): bool => in_array($resource, $this->allowed, true)
        );
        $locale = $this->createStub(ResolverInterface::class);
        $locale->method('getLocale')->willReturn('en_US');
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('formatDateTime')->willReturnCallback(
            static fn (\DateTimeInterface $day): string => $day->format('j M')
        );
        $storeScope = $this->storeScope();

        return new KpiTiles(
            new WidgetScope(new FixedScope($days), $storeScope),
            new WidgetCache($this->createStub(CacheInterface::class), new Json()),
            new SalesOverviewProvider(
                $sales,
                $storeScope,
                $this->orderStatePolicy(),
                $this->periodResolver(),
                $this->moneyFormatter(),
                $this->dailyFigures($sales)
            ),
            new NewCustomersProvider($customers, $storeScope, $this->periodResolver(), $this->dailyFigures($customers)),
            new ReturningCustomersProvider(
                $returning,
                $storeScope,
                $this->orderStatePolicy(),
                $this->periodResolver(),
                $this->dailyFigures($returning)
            ),
            $this->moneyFormatter(),
            new Sparkline(),
            $authorization,
            new Trend($locale, $timezone),
            $this->logger ?? $this->createStub(LoggerInterface::class)
        );
    }

    /**
     * @param array<string, list<array<string, mixed>>|\Throwable> $rows
     * @param int $days
     * @return array<string, array<string, string>> Tiles by id.
     */
    private function tiles(array $rows, int $days = 2): array
    {
        return array_column($this->viewModel($rows, $days)->getTiles(new FixedScope($days)), null, 'id');
    }

    public function testEveryTileShowsItsValueAndChange(): void
    {
        $tiles = $this->tiles([
            'sales' => [
                ['day' => '2026-08-12', 'revenue' => '100', 'orders' => '4'],
                ['day' => '2026-08-13', 'revenue' => '30', 'orders' => '1'],
                ['day' => '2026-08-14', 'revenue' => '120', 'orders' => '2'],
            ],
            'customers' => [
                ['day' => '2026-08-11', 'customers' => '3'],
                ['day' => '2026-08-13', 'customers' => '3'],
            ],
            'returning' => [
                ['day' => '2026-08-12', 'orders' => '4', 'returning_orders' => '1'],
                ['day' => '2026-08-13', 'orders' => '1', 'returning_orders' => '1'],
                ['day' => '2026-08-14', 'orders' => '2', 'returning_orders' => '0'],
            ],
        ]);

        self::assertSame(
            ['sales', 'orders', 'average_order', 'new_customers', 'returning_rate'],
            array_keys($tiles)
        );
        self::assertSame(['USD 150.00', 'up', '50% up'], $this->figure($tiles['sales']));
        self::assertSame(['3', 'down', '25% down'], $this->figure($tiles['orders']));
        self::assertSame(['USD 50.00', 'up', '100% up'], $this->figure($tiles['average_order']));
        self::assertSame(['3', 'level', 'No change'], $this->figure($tiles['new_customers']));
        self::assertSame(['33.3%', 'up', '8.3 points up'], $this->figure($tiles['returning_rate']));
        self::assertSame(
            'Average order value per day from 13 Aug to 14 Aug: lowest USD 30.00, highest USD 60.00.',
            $tiles['average_order']['description']
        );
    }

    public function testAShopWithoutOrdersHasNoAverageRateOrComparison(): void
    {
        $tiles = $this->tiles([]);

        self::assertSame(['USD 0.00', 'none', 'Nothing to compare with'], $this->figure($tiles['sales']));
        self::assertSame(['No orders', 'none', 'Nothing to compare with'], $this->figure($tiles['average_order']));
        self::assertSame(['No orders', 'none', 'Nothing to compare with'], $this->figure($tiles['returning_rate']));
        self::assertSame('', $tiles['average_order']['path']);
        self::assertSame('', $tiles['average_order']['description']);
    }

    /**
     * An average that falls to nothing because nobody ordered is not a 100% drop.
     */
    public function testAPeriodWithoutOrdersDoesNotCompareItsAverage(): void
    {
        $tiles = $this->tiles(['sales' => [['day' => '2026-08-12', 'revenue' => '100', 'orders' => '4']]]);

        self::assertSame(['No orders', 'none', 'Nothing to compare with'], $this->figure($tiles['average_order']));
        self::assertSame(['0', 'down', '100% down'], $this->figure($tiles['orders']));
    }

    public function testALongPeriodDrawsWholeWeeksUpToToday(): void
    {
        $tiles = $this->tiles(['sales' => [['day' => '2026-08-14', 'revenue' => '70', 'orders' => '1']]], 365);

        self::assertSame(52, preg_match_all('/[ML]/', $tiles['sales']['path']));
        self::assertSame(
            'Total sales per week from 16 Aug to 14 Aug: lowest USD 0.00, highest USD 70.00.',
            $tiles['sales']['description']
        );
    }

    public function testATileNeedsTheRightOfItsFigures(): void
    {
        $this->allowed = [KpiTiles::ACL_CUSTOMERS];
        self::assertSame(['new_customers'], array_keys($this->tiles([])));

        $this->allowed = [KpiTiles::ACL_SALES];
        self::assertSame(['sales', 'orders', 'average_order', 'returning_rate'], array_keys($this->tiles([])));

        $this->allowed = [];
        self::assertSame([], $this->tiles([]));
    }

    public function testTheNoteSaysWhatTotalSalesCountsWhenThatTileShows(): void
    {
        $scope = new FixedScope(2);
        $viewModel = $this->viewModel([]);

        $note = $viewModel->getSalesNote($scope, $viewModel->getTiles($scope));
        self::assertStringContainsString('with tax and shipping and after discounts', $note);
        self::assertStringEndsWith('converted to USD.', $note);

        $this->allowed = [KpiTiles::ACL_CUSTOMERS];
        self::assertSame('', $viewModel->getSalesNote($scope, $viewModel->getTiles($scope)));
    }

    public function testAFigureThatFailsIsLoggedAndLeavesTheOthers(): void
    {
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->logger->expects(self::once())->method('error');

        $tiles = $this->tiles(['returning' => new \RuntimeException('Lost connection')]);

        self::assertSame(['sales', 'orders', 'average_order', 'new_customers'], array_keys($tiles));
    }

    /**
     * @param array<string, string> $tile
     * @return array{string, string, string}
     */
    private function figure(array $tile): array
    {
        return [$tile['value'], $tile['direction'], $tile['change']];
    }
}
