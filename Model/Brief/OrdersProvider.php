<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Brief;

use Magento\Sales\Model\Order;
use Nebula\Core\Api\V1\BriefScopeInterface;

/**
 * Orders that wait for the merchant: to invoice, to ship, on hold and payments
 * pending for more than a day. Counts are live, not limited to the period.
 */
class OrdersProvider extends AbstractProvider
{
    protected const SORT_ORDER = 20;
    private const PENDING_PAYMENT_HOURS = 24;

    /**
     * @inheritDoc
     */
    public function getId(): string
    {
        return 'orders';
    }

    /**
     * @inheritDoc
     */
    public function getTitle(): string
    {
        return (string) __('Orders that need you');
    }

    /**
     * @inheritDoc
     */
    public function getAclResource(): ?string
    {
        return 'Magento_Sales::sales_order';
    }

    /**
     * @inheritDoc
     */
    public function getRows(BriefScopeInterface $scope): array
    {
        $connection = $this->connection('sales');
        $table = $this->table('sales_order', 'sales');
        $open = [Order::STATE_NEW, Order::STATE_PROCESSING];
        $base = static fn () => $connection->select()
            ->from($table, ['n' => 'COUNT(*)', 'oldest' => 'MIN(created_at)'])
            ->where('store_id IN (?)', $scope->getStoreIds());

        $toInvoice = $connection->fetchRow(
            $base()->where('state IN (?)', $open)
                ->where('base_total_invoiced IS NULL OR base_total_invoiced < base_grand_total')
        ) ?: [];
        $toShip = $connection->fetchRow(
            $base()->where('state = ?', Order::STATE_PROCESSING)
                ->where('is_virtual = 0')
                ->where('base_total_invoiced >= base_grand_total')
                ->where(sprintf(
                    'entity_id IN (%s)',
                    $connection->select()
                        ->from($this->table('sales_order_item', 'sales'), ['order_id'])
                        ->where('parent_item_id IS NULL')
                        ->where('is_virtual = 0')
                        ->where('qty_shipped + qty_refunded + qty_canceled < qty_ordered')
                ))
        ) ?: [];
        $onHold = $connection->fetchRow($base()->where('state = ?', Order::STATE_HOLDED)) ?: [];
        $pendingPayment = $connection->fetchRow(
            $base()->where('state = ?', Order::STATE_PENDING_PAYMENT)
                ->where('created_at < ?', gmdate('Y-m-d H:i:s', time() - self::PENDING_PAYMENT_HOURS * 3600))
        ) ?: [];

        $grid = $this->url->getUrl('sales/order');
        $rows = [];
        $checks = [
            [$toInvoice, __('Orders to invoice'), __('Invoice'), 'warn'],
            [$toShip, __('Orders to ship'), __('Ship'), 'warn'],
            [$onHold, __('Orders on hold'), __('Review'), 'info'],
            [$pendingPayment, __('Payments pending over a day'), __('Check'), 'err'],
        ];
        foreach ($checks as [$row, $label, $action, $status]) {
            $n = (int) ($row['n'] ?? 0);
            if ($n === 0) {
                continue;
            }
            $rows[] = [
                'label' => (string) $label,
                'value' => $this->count($n),
                'detail' => $this->age((string) ($row['oldest'] ?? '')),
                'status' => $status,
                'action' => ['label' => (string) $action, 'url' => $grid],
            ];
        }

        return $rows;
    }

    /**
     * @param string $oldest UTC timestamp of the oldest order
     * @return string
     */
    private function age(string $oldest): string
    {
        $time = strtotime($oldest . ' UTC');
        if ($time === false || $oldest === '') {
            return '';
        }
        $hours = max(0, (int) floor((time() - $time) / 3600));

        return $hours < 48
            ? (string) __('oldest %1 h', $hours)
            : (string) __('oldest %1 days', intdiv($hours, 24));
    }
}
