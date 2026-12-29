<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard\Service;

use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\DB\Select;
use Magento\Sales\Model\Order;

/**
 * Which orders count as trade on the dashboard: everything except cancelled orders.
 */
class OrderStatePolicy
{
    public const EXCLUDED_STATE = Order::STATE_CANCELED;

    /**
     * Drop excluded orders from a select on `sales_order`.
     *
     * @param Select $select
     * @param string $alias The `sales_order` table alias in that select.
     * @return void
     */
    public function filterSelect(Select $select, string $alias): void
    {
        $select->where($alias . '.state <> ?', self::EXCLUDED_STATE);
    }

    /**
     * Drop excluded orders from an order collection.
     *
     * @param AbstractDb $collection
     * @return void
     */
    public function filterCollection(AbstractDb $collection): void
    {
        $collection->addFieldToFilter('state', ['neq' => self::EXCLUDED_STATE]);
    }
}
