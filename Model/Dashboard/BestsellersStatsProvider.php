<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard;

use Magento\Framework\App\ResourceConnection;
use Nebula\Theme\Model\Dashboard\Service\MoneyFormatter;
use Nebula\Theme\Model\Dashboard\Service\OrderStatePolicy;
use Nebula\Theme\Model\Dashboard\Service\PeriodResolver;
use Nebula\Theme\Model\Dashboard\Service\StoreScope;

class BestsellersStatsProvider
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly StoreScope $storeScope,
        private readonly OrderStatePolicy $orderStatePolicy,
        private readonly PeriodResolver $periodResolver,
        private readonly MoneyFormatter $moneyFormatter,
    ) {
    }

    /**
     * @param int $limit
     * @param int $periodDays
     * @param int|string|array<int|string>|null $storeIds Null for every store view, one id or a list.
     * @return array<string, mixed>
     */
    public function getData(int $limit = 8, int $periodDays = 30, int|string|array|null $storeIds = null): array
    {
        $fromUtc = $this->periodResolver->lastDays($periodDays, $storeIds)->fromUtc;

        $connection = $this->resourceConnection->getConnection();
        $orderTable = $this->resourceConnection->getTableName('sales_order');
        $orderItemTable = $this->resourceConnection->getTableName('sales_order_item');

        $qtyExpr = new \Zend_Db_Expr('SUM(COALESCE(soi.qty_ordered, 0) - COALESCE(soi.qty_canceled, 0))');
        // A row total covers the ordered quantity, so a partly cancelled row counts for what is left.
        $rowRevenue = 'COALESCE(soi.base_row_total_incl_tax, soi.base_row_total, 0)'
            . ' * COALESCE((soi.qty_ordered - COALESCE(soi.qty_canceled, 0)) / NULLIF(soi.qty_ordered, 0), 0)';
        $revenueExpr = new \Zend_Db_Expr(
            'SUM(' . $this->moneyFormatter->amountExpression($rowRevenue, 'so', $storeIds) . ')'
        );

        // Assigned before it is built, not `$connection->select()->from(...)`. `select()` answers a
        // Magento\Framework\DB\Select, but `from()` and the rest are inherited from Zend_Db_Select
        // and declare THAT as their return, so a chained expression is typed as the parent and no
        // longer satisfies fetchAll(). Splitting the two keeps the type the adapter actually gave.
        $rowsSelect = $connection->select();
        $rowsSelect
            ->from(
                ['soi' => $orderItemTable],
                [
                    'product_id' => 'product_id',
                    'name' => new \Zend_Db_Expr('MAX(COALESCE(soi.name, ""))'),
                    'sku' => new \Zend_Db_Expr('MAX(COALESCE(soi.sku, ""))'),
                    'qty_ordered' => $qtyExpr,
                    'revenue' => $revenueExpr,
                    'order_count' => new \Zend_Db_Expr('COUNT(DISTINCT so.entity_id)'),
                ]
            )
            ->joinInner(['so' => $orderTable], 'so.entity_id = soi.order_id', [])
            ->where('so.created_at >= ?', $fromUtc)
            ->where('soi.parent_item_id IS NULL')
            ->group('soi.product_id')
            ->having($qtyExpr . ' > 0')
            ->order($qtyExpr . ' DESC')
            ->limit($limit);

        // Both selects get the clause, so the ranked rows cannot report a scoped period against an
        // unscoped summary.
        $this->orderStatePolicy->filterSelect($rowsSelect, 'so');
        $this->storeScope->filterSelect($rowsSelect, 'so.store_id', $storeIds);

        $summarySelect = $connection->select();
        $summarySelect
            ->from(
                ['soi' => $orderItemTable],
                [
                    'total_units' => $qtyExpr,
                    'total_revenue' => $revenueExpr,
                    'unique_products' => new \Zend_Db_Expr('COUNT(DISTINCT soi.product_id)'),
                    'orders' => new \Zend_Db_Expr('COUNT(DISTINCT so.entity_id)'),
                ]
            )
            ->joinInner(['so' => $orderTable], 'so.entity_id = soi.order_id', [])
            ->where('so.created_at >= ?', $fromUtc)
            ->where('soi.parent_item_id IS NULL');

        $this->orderStatePolicy->filterSelect($summarySelect, 'so');
        $this->storeScope->filterSelect($summarySelect, 'so.store_id', $storeIds);

        $rows = $this->normalizeRows($connection->fetchAll($rowsSelect));
        $summaryRow = $connection->fetchRow($summarySelect) ?: [];

        $totalUnits = (float) ($summaryRow['total_units'] ?? 0.0);
        $orderCount = (int) ($summaryRow['orders'] ?? 0);
        $currencyCode = $this->moneyFormatter->currencyCode($storeIds);

        return [
            'limit' => $limit,
            'period_days' => $periodDays,
            'currency_code' => $currencyCode,
            'last_updated' => gmdate('c'),
            'summary' => [
                'total_units' => (int) round($totalUnits),
                'total_revenue' => round((float) ($summaryRow['total_revenue'] ?? 0.0), 2),
                'unique_products' => (int) ($summaryRow['unique_products'] ?? 0),
                'avg_units_per_order' => $orderCount > 0 ? round($totalUnits / $orderCount, 1) : 0.0,
            ],
            'rows' => $rows,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function normalizeRows(array $rows): array
    {
        return array_map(static function (array $row): array {
            return [
                'product_id' => (int) ($row['product_id'] ?? 0),
                'name' => (string) ($row['name'] ?? ''),
                'sku' => (string) ($row['sku'] ?? ''),
                'qty_ordered' => (int) round((float) ($row['qty_ordered'] ?? 0.0)),
                'revenue' => round((float) ($row['revenue'] ?? 0.0), 2),
                'order_count' => (int) ($row['order_count'] ?? 0),
            ];
        }, $rows);
    }
}
