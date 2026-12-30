<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel\Dashboard;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Theme\Api\V1\DashboardScopeInterface;
use Nebula\Theme\Model\Dashboard\NewCustomersProvider;
use Nebula\Theme\Model\Dashboard\ReturningCustomersProvider;
use Nebula\Theme\Model\Dashboard\SalesOverviewProvider;
use Nebula\Theme\Model\Dashboard\Service\MoneyFormatter;
use Nebula\Theme\Model\Dashboard\Service\WidgetCache;
use Nebula\Theme\Model\Dashboard\Service\WidgetScope;
use Psr\Log\LoggerInterface;

/**
 * The key figures of a period as tiles: a value, its change against the period before and a line
 * per day. An admin only gets the tiles their role allows.
 */
class KpiTiles implements ArgumentInterface
{
    public const ACL_SALES = 'Magento_Sales::sales';
    public const ACL_CUSTOMERS = 'Magento_Customer::customer';

    /** Longer periods get one point per week, because their days no longer fit in a tile. */
    private const MAX_DAILY_POINTS = 90;

    public function __construct(
        private readonly WidgetScope $widgetScope,
        private readonly WidgetCache $cache,
        private readonly SalesOverviewProvider $salesOverview,
        private readonly NewCustomersProvider $newCustomers,
        private readonly ReturningCustomersProvider $returningCustomers,
        private readonly MoneyFormatter $moneyFormatter,
        private readonly Sparkline $sparkline,
        private readonly AuthorizationInterface $authorization,
        private readonly ResolverInterface $localeResolver,
        private readonly TimezoneInterface $timezone,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param DataObject $block Its `period_days` and `store_ids` win over the page's scope.
     * @return DashboardScopeInterface
     */
    public function getScope(DataObject $block): DashboardScopeInterface
    {
        return $this->widgetScope->forBlock($block);
    }

    /**
     * @param DashboardScopeInterface $scope
     * @return list<array{
     *     id: string,
     *     label: string,
     *     value: string,
     *     direction: string,
     *     change: string,
     *     path: string,
     *     description: string
     * }> `direction` is up, down, level or none.
     */
    public function getTiles(DashboardScopeInterface $scope): array
    {
        $tiles = [];
        if ($this->authorization->isAllowed(self::ACL_SALES)) {
            $tiles = [...$tiles, ...$this->guard(fn (): array => $this->salesTiles($scope))];
        }
        if ($this->authorization->isAllowed(self::ACL_CUSTOMERS)) {
            $tiles = [...$tiles, ...$this->guard(fn (): array => $this->newCustomersTile($scope))];
        }
        if ($this->authorization->isAllowed(self::ACL_SALES)) {
            $tiles = [...$tiles, ...$this->guard(fn (): array => $this->returningTile($scope))];
        }

        return $tiles;
    }

    /**
     * What the total sales tile counts, or an empty string when that tile is not shown.
     *
     * @param DashboardScopeInterface $scope
     * @param list<array<string, string>> $tiles
     * @return string
     */
    public function getSalesNote(DashboardScopeInterface $scope, array $tiles): string
    {
        if (!in_array('sales', array_column($tiles, 'id'), true)) {
            return '';
        }

        return (string) __(
            'Total sales counts every order that is not cancelled, with tax and shipping and after discounts. '
            . 'Refunds are not deducted, and other currencies are converted to %1.',
            $this->moneyFormatter->currencyCode($scope->getStoreIds())
        );
    }

    /**
     * One figure that fails must not take the dashboard down.
     *
     * @param callable(): list<array<string, string>> $load
     * @return list<array<string, string>>
     */
    private function guard(callable $load): array
    {
        try {
            return $load();
        } catch (\Throwable $e) {
            $this->logger->error('Dashboard figures failed', ['exception' => $e]);

            return [];
        }
    }

    /**
     * @param DashboardScopeInterface $scope
     * @return list<array<string, string>>
     */
    private function salesTiles(DashboardScopeInterface $scope): array
    {
        $data = $this->figures('sales_overview', $scope, $this->salesOverview->getData(...));
        $summary = $data['summary'];
        $hasOrders = $summary['orders'] > 0;
        $money = fn (float $amount): string => $this->moneyFormatter->format($amount, $scope->getStoreIds());

        return [
            $this->tile(
                'sales',
                (string) __('Total sales'),
                $summary['revenue'],
                $this->percentChange($summary['revenue'], $summary['previous_revenue']),
                $this->series($data['trend'], 'revenue'),
                $data['trend'],
                $money
            ),
            $this->tile(
                'orders',
                (string) __('Orders'),
                $summary['orders'],
                $this->percentChange($summary['orders'], $summary['previous_orders']),
                $this->series($data['trend'], 'orders'),
                $data['trend'],
                $this->number(...)
            ),
            $this->tile(
                'average_order',
                (string) __('Average order value'),
                $hasOrders ? $summary['avg_order_value'] : null,
                $this->percentChange(
                    $summary['avg_order_value'],
                    $hasOrders ? $summary['previous_avg_order_value'] : 0
                ),
                $this->series($data['trend'], 'revenue', 'orders'),
                $data['trend'],
                $money
            ),
        ];
    }

    /**
     * @param DashboardScopeInterface $scope
     * @return list<array<string, string>>
     */
    private function newCustomersTile(DashboardScopeInterface $scope): array
    {
        $data = $this->figures(
            'new_customers',
            $scope,
            fn (int $days, ?array $storeIds): array => array_intersect_key(
                $this->newCustomers->getData($days, $storeIds),
                ['customers' => true, 'previous_customers' => true, 'trend' => true]
            )
        );

        return [$this->tile(
            'new_customers',
            (string) __('New customers'),
            $data['customers'],
            $this->percentChange($data['customers'], $data['previous_customers']),
            $this->series($data['trend'], 'customers'),
            $data['trend'],
            $this->number(...)
        )];
    }

    /**
     * @param DashboardScopeInterface $scope
     * @return list<array<string, string>>
     */
    private function returningTile(DashboardScopeInterface $scope): array
    {
        $data = $this->figures('returning_customers', $scope, $this->returningCustomers->getData(...));

        return [$this->tile(
            'returning_rate',
            (string) __('Returning customer rate'),
            $data['summary']['rate_pct'],
            $this->pointChange($data['summary']['delta_points']),
            $this->series($data['trend'], 'returning_orders', 'orders', 100.0),
            $data['trend'],
            fn (float $rate): string => $this->number($rate) . '%'
        )];
    }

    /**
     * @param string $name
     * @param DashboardScopeInterface $scope
     * @param callable(int, list<int>|null): array<string, mixed> $load
     * @return array<string, mixed>
     */
    private function figures(string $name, DashboardScopeInterface $scope, callable $load): array
    {
        return $this->cache->get(
            $name,
            $scope,
            static fn (): array => $load($scope->getPeriodDays(), $scope->getStoreIds())
        );
    }

    /**
     * @param string $id
     * @param string $label
     * @param int|float|null $value Null when there is nothing to measure.
     * @param array{0: string, 1: string} $change Direction and text.
     * @param list<float|null> $series
     * @param list<array<string, mixed>> $trend
     * @param callable(float): string $format
     * @return array<string, string>
     */
    private function tile(
        string $id,
        string $label,
        int|float|null $value,
        array $change,
        array $series,
        array $trend,
        callable $format
    ): array {
        return [
            'id' => $id,
            'label' => $label,
            'value' => $value === null ? (string) __('No orders') : $format((float) $value),
            'direction' => $change[0],
            'change' => $change[1],
            'path' => $this->sparkline->path($series),
            'description' => $this->describe($label, $series, $trend, $format),
        ];
    }

    /**
     * The points of the line: a sum per day or week, or one sum divided by another. A day without
     * the second one has no value.
     *
     * @param list<array<string, mixed>> $trend
     * @param string $sum
     * @param string|null $per
     * @param float $factor
     * @return list<float|null>
     */
    private function series(array $trend, string $sum, ?string $per = null, float $factor = 1.0): array
    {
        return array_map(static function (array $days) use ($sum, $per, $factor): ?float {
            $total = (float) array_sum(array_column($days, $sum));
            if ($per === null) {
                return $total;
            }
            $divisor = (float) array_sum(array_column($days, $per));

            return $divisor > 0.0 ? $total / $divisor * $factor : null;
        }, $this->buckets($trend));
    }

    /**
     * The days of each point. Weeks are counted back from today, and the days left over at the
     * start are dropped: a short first week would look like a fall.
     *
     * @param list<array<string, mixed>> $trend
     * @return list<list<array<string, mixed>>>
     */
    private function buckets(array $trend): array
    {
        $size = count($trend) > self::MAX_DAILY_POINTS ? 7 : 1;

        return array_chunk(array_slice($trend, count($trend) % $size), $size);
    }

    /**
     * The line in one sentence, for whoever cannot see it.
     *
     * @param string $label
     * @param list<float|null> $series
     * @param list<array<string, mixed>> $trend
     * @param callable(float): string $format
     * @return string
     */
    private function describe(string $label, array $series, array $trend, callable $format): string
    {
        $known = array_filter($series, static fn (?float $value): bool => $value !== null);
        if ($known === []) {
            return '';
        }
        $buckets = $this->buckets($trend);
        $first = $this->date((string) $buckets[0][0]['date']);
        $last = $this->date((string) $trend[count($trend) - 1]['date']);
        $figures = [$label, $first, $last, $format(min($known)), $format(max($known))];

        return (string) (count($buckets[0]) > 1
            ? __('%1 per week from %2 to %3: lowest %4, highest %5.', ...$figures)
            : __('%1 per day from %2 to %3: lowest %4, highest %5.', ...$figures));
    }

    /**
     * @param int|float $now
     * @param int|float $before
     * @return array{0: string, 1: string}
     */
    private function percentChange(int|float $now, int|float $before): array
    {
        if ($before <= 0) {
            return ['none', (string) __('Nothing to compare with')];
        }
        $percent = round(($now - $before) / $before * 100, 1);

        return match (true) {
            $percent > 0 => ['up', (string) __('%1% up', $this->number($percent))],
            $percent < 0 => ['down', (string) __('%1% down', $this->number(-$percent))],
            default => ['level', (string) __('No change')],
        };
    }

    /**
     * @param float|int|null $points
     * @return array{0: string, 1: string}
     */
    private function pointChange(float|int|null $points): array
    {
        return match (true) {
            $points === null => ['none', (string) __('Nothing to compare with')],
            $points > 0 => ['up', (string) __('%1 points up', $this->number($points))],
            $points < 0 => ['down', (string) __('%1 points down', $this->number(-$points))],
            default => ['level', (string) __('No change')],
        };
    }

    private function number(int|float $value): string
    {
        $formatter = new \NumberFormatter($this->localeResolver->getLocale(), \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 1);

        return (string) $formatter->format($value);
    }

    /**
     * @param string $day A store-local day as `Y-m-d`.
     * @return string
     */
    private function date(string $day): string
    {
        return $this->timezone->formatDateTime(
            new \DateTimeImmutable($day, new \DateTimeZone('UTC')),
            \IntlDateFormatter::MEDIUM,
            \IntlDateFormatter::NONE,
            $this->localeResolver->getLocale(),
            'UTC'
        );
    }
}
