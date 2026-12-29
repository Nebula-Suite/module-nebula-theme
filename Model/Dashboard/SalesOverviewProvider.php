<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard;

use Magento\Framework\App\ResourceConnection;
use Nebula\Theme\Model\Dashboard\Service\DailyFigures;
use Nebula\Theme\Model\Dashboard\Service\MoneyFormatter;
use Nebula\Theme\Model\Dashboard\Service\OrderStatePolicy;
use Nebula\Theme\Model\Dashboard\Service\PeriodResolver;
use Nebula\Theme\Model\Dashboard\Service\StoreScope;

/**
 * Revenue, orders and average order value per day, for a period and the period before it. The
 * totals are the sums of the days, so a chart and its headline cannot disagree.
 */
class SalesOverviewProvider
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly StoreScope $storeScope,
        private readonly OrderStatePolicy $orderStatePolicy,
        private readonly PeriodResolver $periodResolver,
        private readonly MoneyFormatter $moneyFormatter,
        private readonly DailyFigures $dailyFigures,
    ) {
    }

    /**
     * @param int $periodDays
     * @param int|string|array<int|string>|null $storeIds Null for every store view, one id or a list.
     * @return array<string, mixed>
     */
    public function getData(int $periodDays = 30, int|string|array|null $storeIds = null): array
    {
        $select = $this->resourceConnection->getConnection()->select();
        $select->from(['o' => $this->resourceConnection->getTableName('sales_order')], [
            'revenue' => new \Zend_Db_Expr(
                'SUM(' . $this->moneyFormatter->amountExpression('o.base_grand_total', 'o', $storeIds) . ')'
            ),
            'orders' => new \Zend_Db_Expr('COUNT(*)'),
        ]);
        $this->orderStatePolicy->filterSelect($select, 'o');
        $this->storeScope->filterSelect($select, 'o.store_id', $storeIds);

        $days = $this->dailyFigures->fetch(
            $select,
            'o.created_at',
            $this->periodResolver->lastDays($periodDays, $storeIds),
            ['revenue' => 0.0, 'orders' => 0]
        );
        $current = $this->totals($days['current']);
        $previous = $this->totals($days['previous']);
        $today = $days['current'][count($days['current']) - 1];

        return [
            'currency_code' => $this->moneyFormatter->currencyCode($storeIds),
            'period_days' => $periodDays,
            'last_updated' => gmdate('c'),
            'summary' => [
                'revenue' => round($current['revenue'], 2),
                'orders' => $current['orders'],
                'avg_order_value' => round($current['average'], 2),
                'today_orders' => $today['orders'],
                'delta_revenue_pct' => $this->deltaPercent($current['revenue'], $previous['revenue']),
                'delta_orders_pct' => $this->deltaPercent($current['orders'], $previous['orders']),
                'delta_avg_order_value_pct' => $this->deltaPercent($current['average'], $previous['average']),
                'previous_revenue' => round($previous['revenue'], 2),
                'previous_orders' => $previous['orders'],
                'previous_avg_order_value' => round($previous['average'], 2),
            ],
            'trend' => $this->trend($days['current']),
            'previous_trend' => $this->trend($days['previous']),
        ];
    }

    /**
     * @param list<array<string, mixed>> $days
     * @return array{revenue: float, orders: int, average: float}
     */
    private function totals(array $days): array
    {
        $revenue = (float) array_sum(array_column($days, 'revenue'));
        $orders = (int) array_sum(array_column($days, 'orders'));

        return ['revenue' => $revenue, 'orders' => $orders, 'average' => $this->average($revenue, $orders)];
    }

    /**
     * @param list<array<string, mixed>> $days
     * @return list<array<string, mixed>>
     */
    private function trend(array $days): array
    {
        return array_map(fn (array $day): array => [
            'date' => $day['date'],
            'label' => $day['label'],
            'revenue' => round($day['revenue'], 2),
            'orders' => $day['orders'],
            'avg_order_value' => round($this->average($day['revenue'], $day['orders']), 2),
        ], $days);
    }

    private function average(float $revenue, int $orders): float
    {
        return $orders > 0 ? $revenue / $orders : 0.0;
    }

    private function deltaPercent(float $current, float $previous): float
    {
        if ($previous <= 0.0) {
            return $current > 0.0 ? 100.0 : 0.0;
        }

        return round((($current - $previous) / $previous) * 100.0, 1);
    }
}
