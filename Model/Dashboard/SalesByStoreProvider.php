<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard;

use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Theme\Model\Dashboard\Service\MoneyFormatter;
use Nebula\Theme\Model\Dashboard\Service\OrderStatePolicy;
use Nebula\Theme\Model\Dashboard\Service\PeriodResolver;
use Nebula\Theme\Model\Dashboard\Service\StoreScope;

/**
 * Revenue and orders per store view in a period, highest revenue first. All rows are in one
 * currency, so that they can be compared.
 */
class SalesByStoreProvider
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly StoreManagerInterface $storeManager,
        private readonly StoreScope $storeScope,
        private readonly OrderStatePolicy $orderStatePolicy,
        private readonly PeriodResolver $periodResolver,
        private readonly MoneyFormatter $moneyFormatter,
    ) {
    }

    /**
     * @param int $periodDays
     * @param int|string|array<int|string>|null $storeIds Null for every store view, one id or a list.
     * @return array<string, mixed>
     */
    public function getData(int $periodDays = 30, int|string|array|null $storeIds = null): array
    {
        $connection = $this->resourceConnection->getConnection();
        $select = $connection->select();
        $select
            ->from(['o' => $this->resourceConnection->getTableName('sales_order')], [
                // Deleting a store view leaves its orders with NULL here.
                'store_id' => new \Zend_Db_Expr('COALESCE(o.store_id, 0)'),
                'revenue' => new \Zend_Db_Expr(
                    'SUM(' . $this->moneyFormatter->amountExpression('o.base_grand_total', 'o', $storeIds) . ')'
                ),
                'orders' => new \Zend_Db_Expr('COUNT(*)'),
            ])
            ->where('o.created_at >= ?', $this->periodResolver->lastDays($periodDays, $storeIds)->fromUtc)
            ->group(new \Zend_Db_Expr('COALESCE(o.store_id, 0)'));
        $this->orderStatePolicy->filterSelect($select, 'o');
        $this->storeScope->filterSelect($select, 'o.store_id', $storeIds);

        $sales = array_column($connection->fetchAll($select), null, 'store_id');
        $total = (float) array_sum(array_column($sales, 'revenue'));
        $scope = $this->storeScope->storeIds($storeIds);

        $rows = [];
        foreach ($this->storeManager->getStores() as $store) {
            $id = (int) $store->getId();
            $listed = $scope === null ? (bool) $store->getIsActive() : in_array($id, $scope, true);
            if ($listed || isset($sales[$id])) {
                $rows[] = $this->row($id, (string) $store->getName(), $sales[$id] ?? [], $total);
            }
        }
        if (isset($sales[0])) {
            $rows[] = $this->row(null, (string) __('Deleted store views'), $sales[0], $total);
        }
        usort($rows, static fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

        return [
            'currency_code' => $this->moneyFormatter->currencyCode($storeIds),
            'period_days' => $periodDays,
            'last_updated' => gmdate('c'),
            'total_revenue' => round($total, 2),
            'rows' => $rows,
        ];
    }

    /**
     * @param int|null $storeId
     * @param string $name
     * @param array<string, mixed> $sales
     * @param float $total
     * @return array{store_id: int|null, name: string, revenue: float, orders: int, share_pct: float}
     */
    private function row(?int $storeId, string $name, array $sales, float $total): array
    {
        $revenue = (float) ($sales['revenue'] ?? 0.0);

        return [
            'store_id' => $storeId,
            'name' => $name,
            'revenue' => round($revenue, 2),
            'orders' => (int) ($sales['orders'] ?? 0),
            'share_pct' => $total > 0.0 ? round($revenue / $total * 100, 1) : 0.0,
        ];
    }
}
