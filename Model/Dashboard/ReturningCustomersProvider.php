<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Nebula\Theme\Model\Dashboard\Service\DailyFigures;
use Nebula\Theme\Model\Dashboard\Service\OrderStatePolicy;
use Nebula\Theme\Model\Dashboard\Service\PeriodResolver;
use Nebula\Theme\Model\Dashboard\Service\StoreScope;

/**
 * The share of orders in a period whose buyer had ordered before, guests included.
 *
 * An earlier order counts when it has the same customer account or the same email address, in any
 * store view and at any time, unless it was cancelled.
 */
class ReturningCustomersProvider
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly StoreScope $storeScope,
        private readonly OrderStatePolicy $orderStatePolicy,
        private readonly PeriodResolver $periodResolver,
        private readonly DailyFigures $dailyFigures,
    ) {
    }

    /**
     * Rates are percentages, and null without orders: there is no share of nothing.
     *
     * @param int $periodDays
     * @param int|string|array<int|string>|null $storeIds Null for every store view, one id or a list.
     * @return array<string, mixed>
     */
    public function getData(int $periodDays = 30, int|string|array|null $storeIds = null): array
    {
        $period = $this->periodResolver->lastDays($periodDays, $storeIds);

        $select = $this->resourceConnection->getConnection()->select();
        $select
            ->from(['o' => $this->resourceConnection->getTableName('sales_order')], [
                'orders' => new \Zend_Db_Expr('COUNT(*)'),
                'returning_orders' => new \Zend_Db_Expr(sprintf(
                    'SUM(IF(by_email.first_at < o.created_at OR EXISTS (%s), 1, 0))',
                    $this->earlierAccountOrder()
                )),
            ])
            ->joinLeft(
                ['by_email' => $this->firstOrderByEmail()],
                'by_email.email_key = ' . $this->emailKey('o'),
                []
            );
        $this->orderStatePolicy->filterSelect($select, 'o');
        $this->storeScope->filterSelect($select, 'o.store_id', $storeIds);

        $days = $this->dailyFigures->fetch(
            $select,
            'o.created_at',
            $period,
            ['orders' => 0, 'returning_orders' => 0]
        );
        $current = $this->totals($days['current']);
        $previous = $this->totals($days['previous']);

        return [
            'period_days' => $periodDays,
            'last_updated' => gmdate('c'),
            'summary' => [
                'rate_pct' => $current['rate_pct'],
                'orders' => $current['orders'],
                'returning_orders' => $current['returning_orders'],
                'previous_rate_pct' => $previous['rate_pct'],
                'previous_orders' => $previous['orders'],
                'previous_returning_orders' => $previous['returning_orders'],
                'delta_points' => $current['rate_pct'] !== null && $previous['rate_pct'] !== null
                    ? round($current['rate_pct'] - $previous['rate_pct'], 1)
                    : null,
            ],
            'trend' => $this->trend($days['current']),
            'previous_trend' => $this->trend($days['previous']),
        ];
    }

    /**
     * The first order ever of each email address.
     *
     * @return Select
     */
    private function firstOrderByEmail(): Select
    {
        $select = $this->resourceConnection->getConnection()->select();
        $select
            ->from(['f' => $this->resourceConnection->getTableName('sales_order')], [
                'email_key' => new \Zend_Db_Expr($this->emailKey('f')),
                'first_at' => new \Zend_Db_Expr('MIN(f.created_at)'),
            ])
            // Also leaves out '', which would make every order without an address one buyer.
            ->where('LENGTH(f.customer_email) > 0')
            ->group('email_key');
        $this->orderStatePolicy->filterSelect($select, 'f');

        return $select;
    }

    /**
     * An earlier order of the same customer account as order `o`.
     *
     * @return Select
     */
    private function earlierAccountOrder(): Select
    {
        $select = $this->resourceConnection->getConnection()->select();
        $select
            ->from(['e' => $this->resourceConnection->getTableName('sales_order')], [new \Zend_Db_Expr('1')])
            ->where('e.customer_id = o.customer_id')
            ->where('e.created_at < o.created_at');
        $this->orderStatePolicy->filterSelect($select, 'e');

        return $select;
    }

    /**
     * SQL for a 60 bit number that stands for the email address.
     *
     * `customer_email` has no index, and grouping or joining a large order table on the text itself
     * takes several times longer than on a number.
     *
     * @param string $alias
     * @return string
     */
    private function emailKey(string $alias): string
    {
        return sprintf('CAST(CONV(LEFT(MD5(LOWER(%s.customer_email)), 15), 16, 10) AS UNSIGNED)', $alias);
    }

    /**
     * @param list<array<string, mixed>> $days
     * @return array{orders: int, returning_orders: int, rate_pct: float|null}
     */
    private function totals(array $days): array
    {
        $orders = (int) array_sum(array_column($days, 'orders'));
        $returning = (int) array_sum(array_column($days, 'returning_orders'));

        return [
            'orders' => $orders,
            'returning_orders' => $returning,
            'rate_pct' => $this->rate($returning, $orders),
        ];
    }

    /**
     * @param list<array<string, mixed>> $days
     * @return list<array<string, mixed>>
     */
    private function trend(array $days): array
    {
        return array_map(
            fn (array $day): array => $day + ['rate_pct' => $this->rate($day['returning_orders'], $day['orders'])],
            $days
        );
    }

    private function rate(int $returning, int $orders): ?float
    {
        return $orders > 0 ? round($returning / $orders * 100, 1) : null;
    }
}
