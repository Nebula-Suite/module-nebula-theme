<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard;

use Magento\Framework\App\ResourceConnection;
use Nebula\Theme\Model\Dashboard\Service\MoneyFormatter;
use Nebula\Theme\Model\Dashboard\Service\OrderStatePolicy;
use Nebula\Theme\Model\Dashboard\Service\PeriodResolver;
use Nebula\Theme\Model\Dashboard\Service\StoreScope;

/**
 * The KPI cards: Lifetime Sales and Average Order for the `sales` metric, the period's Revenue,
 * Tax, Shipping and Quantity for `totals`. Only the chosen metric's query runs.
 */
class KpiCardsProvider
{
    public const METRIC_SALES = 'sales';
    public const METRIC_TOTALS = 'totals';

    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly StoreScope $storeScope,
        private readonly OrderStatePolicy $orderStatePolicy,
        private readonly PeriodResolver $periodResolver,
        private readonly MoneyFormatter $moneyFormatter,
    ) {
    }

    /**
     * Build the payload for one metric. An unknown metric falls back to `sales`.
     *
     * @param string $metric METRIC_SALES or METRIC_TOTALS.
     * @param int $periodDays The totals window in days.
     * @param int|string|array<int|string>|null $storeIds Null for every store view, one id or a list.
     * @return array<string, mixed>
     */
    public function getData(
        string $metric = self::METRIC_SALES,
        int $periodDays = 30,
        int|string|array|null $storeIds = null
    ): array {
        $metric = $metric === self::METRIC_TOTALS ? self::METRIC_TOTALS : self::METRIC_SALES;

        $data = [
            'metric' => $metric,
            'currency_code' => $this->moneyFormatter->currencyCode($storeIds),
            'period_days' => $periodDays,
            'last_updated' => gmdate('c'),
        ];

        if ($metric === self::METRIC_TOTALS) {
            $period = $this->getTotals($this->periodResolver->lastDays($periodDays, $storeIds)->fromUtc, $storeIds);
            $data['totals_cards'] = [
                'revenue' => round($period['revenue'], 2),
                'tax' => round($period['tax'], 2),
                'shipping' => round($period['shipping'], 2),
                'quantity' => (int) round($period['quantity']),
            ];

            return $data;
        }

        $lifetime = $this->getTotals(null, $storeIds);
        $averageOrder = $lifetime['orders'] > 0
            ? ($lifetime['revenue'] / $lifetime['orders'])
            : 0.0;
        $data['sales_cards'] = [
            'lifetime_sales' => round($lifetime['revenue'], 2),
            'average_order' => round($averageOrder, 2),
        ];

        return $data;
    }

    /**
     * @param string|null $fromUtc Null for the whole order history.
     * @param int|string|array<int|string>|null $storeIds
     * @return array{revenue: float, orders: int, tax: float, shipping: float, quantity: float}
     */
    private function getTotals(?string $fromUtc, int|string|array|null $storeIds): array
    {
        $connection = $this->resourceConnection->getConnection();
        $sum = fn (string $column): \Zend_Db_Expr => new \Zend_Db_Expr(
            'SUM(' . $this->moneyFormatter->amountExpression($column, 'o', $storeIds) . ')'
        );

        $select = $connection->select();
        $select->from(['o' => $this->resourceConnection->getTableName('sales_order')], [
            'revenue' => $sum('o.base_grand_total'),
            'orders' => new \Zend_Db_Expr('COUNT(*)'),
            'tax' => $sum('o.base_tax_amount'),
            'shipping' => $sum('o.base_shipping_amount'),
            'quantity' => new \Zend_Db_Expr('SUM(o.total_qty_ordered)'),
        ]);
        $this->orderStatePolicy->filterSelect($select, 'o');
        $this->storeScope->filterSelect($select, 'o.store_id', $storeIds);
        if ($fromUtc !== null) {
            $select->where('o.created_at >= ?', $fromUtc);
        }

        $row = $connection->fetchRow($select) ?: [];

        return [
            'revenue' => (float) ($row['revenue'] ?? 0.0),
            'orders' => (int) ($row['orders'] ?? 0),
            'tax' => (float) ($row['tax'] ?? 0.0),
            'shipping' => (float) ($row['shipping'] ?? 0.0),
            'quantity' => (float) ($row['quantity'] ?? 0.0),
        ];
    }
}
