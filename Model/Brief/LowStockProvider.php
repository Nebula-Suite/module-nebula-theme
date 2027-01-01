<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Brief;

use Magento\Backend\Model\UrlInterface;
use Magento\CatalogInventory\Model\Configuration as StockConfiguration;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Sales\Model\Order;
use Nebula\Core\Api\V1\BriefScopeInterface;

/**
 * Products at or under their notify quantity, ordered by how many days of stock are
 * left at the period's sales rate. Without the sales right no order is read, so rows
 * carry no rate and are ordered by quantity. Reads cataloginventory_stock_item, which MSI keeps
 * in step for the default source; per-source stock is a follow-up.
 */
class LowStockProvider extends AbstractProvider
{
    protected const SORT_ORDER = 40;
    private const LIMIT = 5;
    private const CANDIDATES = 50;
    private const ACL_SALES = 'Magento_Sales::sales';

    public function __construct(
        ResourceConnection $resource,
        UrlInterface $url,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly AuthorizationInterface $authorization,
        ?int $sortOrder = null
    ) {
        parent::__construct($resource, $url, $sortOrder);
    }

    /**
     * @inheritDoc
     */
    public function getId(): string
    {
        return 'low_stock';
    }

    /**
     * @inheritDoc
     */
    public function getTitle(): string
    {
        return (string) __('Low stock');
    }

    /**
     * @inheritDoc
     */
    public function getAclResource(): ?string
    {
        return 'Magento_Catalog::products';
    }

    /**
     * @inheritDoc
     */
    public function getRows(BriefScopeInterface $scope): array
    {
        $connection = $this->connection();
        $notifyDefault = (float) $this->scopeConfig->getValue(StockConfiguration::XML_PATH_NOTIFY_STOCK_QTY);
        $manageDefault = (int) $this->scopeConfig->isSetFlag(StockConfiguration::XML_PATH_MANAGE_STOCK);
        $notify = $connection->getCheckSql('s.use_config_notify_stock_qty = 1', (string) $notifyDefault, 's.notify_stock_qty');
        $manage = $connection->getCheckSql('s.use_config_manage_stock = 1', (string) $manageDefault, 's.manage_stock');

        $candidates = $connection->fetchAll(
            $connection->select()
                ->from(['s' => $this->table('cataloginventory_stock_item')], ['product_id', 'qty'])
                ->join(['p' => $this->table('catalog_product_entity')], 'p.entity_id = s.product_id', ['sku'])
                ->where('p.type_id IN (?)', ['simple', 'virtual', 'downloadable'])
                ->where('s.website_id = 0')
                ->where($manage . ' = 1')
                ->where('s.qty <= ' . $notify)
                ->order('s.qty ASC')
                ->limit(self::CANDIDATES)
        );
        if ($candidates === []) {
            return [];
        }

        $ids = array_map(static fn (array $row): int => (int) $row['product_id'], $candidates);
        $showSales = $this->authorization->isAllowed(self::ACL_SALES);
        $sold = $showSales ? $this->soldPerProduct($scope, $ids) : [];
        $days = max(1, $scope->getPeriodDays());

        $rows = [];
        foreach ($candidates as $row) {
            $id = (int) $row['product_id'];
            $qty = max(0.0, (float) $row['qty']);
            $perDay = ($sold[$id]['qty'] ?? 0.0) / $days;
            $result = [
                'sort' => $perDay > 0 ? $qty / $perDay : PHP_FLOAT_MAX,
                'label' => (string) ($sold[$id]['name'] ?? $row['sku']),
                'value' => (string) __('%1 left', $this->count($qty)),
                'status' => $qty <= 0 ? 'err' : 'warn',
                'action' => [
                    'label' => (string) __('Open product'),
                    'url' => $this->url->getUrl('catalog/product/edit', ['id' => $id]),
                ],
            ];
            if ($showSales) {
                $result['detail'] = $perDay > 0
                    ? (string) __('sells %1 a day, about %2 days left', round($perDay, 1), $this->count(floor($qty / $perDay)))
                    : (string) __('no sales this period');
            }
            $rows[] = $result;
        }
        usort($rows, static fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return array_map(static function (array $row): array {
            unset($row['sort']);
            return $row;
        }, array_slice($rows, 0, self::LIMIT));
    }

    /**
     * @param BriefScopeInterface $scope
     * @param int[] $productIds
     * @return array<int, array{qty: float, name: string}>
     */
    private function soldPerProduct(BriefScopeInterface $scope, array $productIds): array
    {
        $connection = $this->connection('sales');
        $select = $connection->select()
            ->from(['i' => $this->table('sales_order_item', 'sales')], [
                'product_id',
                'qty' => 'SUM(i.qty_ordered)',
                'name' => 'MAX(i.name)',
            ])
            ->join(['o' => $this->table('sales_order', 'sales')], 'o.entity_id = i.order_id', [])
            ->where('i.product_id IN (?)', $productIds)
            ->where('o.state <> ?', Order::STATE_CANCELED)
            ->where('o.store_id IN (?)', $scope->getStoreIds())
            ->where('o.created_at >= ?', $this->sqlTime($scope->getPeriodStart()))
            ->where('o.created_at < ?', $this->sqlTime($scope->getPeriodEnd()))
            ->group('i.product_id');
        $result = [];
        foreach ($connection->fetchAll($select) as $row) {
            $result[(int) $row['product_id']] = ['qty' => (float) $row['qty'], 'name' => (string) $row['name']];
        }

        return $result;
    }
}
