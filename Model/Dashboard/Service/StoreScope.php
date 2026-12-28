<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard\Service;

use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\DB\Select;

/**
 * The store filter every dashboard provider shares: '' is every store view, and 0 is the admin
 * store, which is never a filter either. Ids are not checked for existence, that is up to the caller.
 */
class StoreScope
{
    /**
     * The store view id to filter on, or null for every store view.
     *
     * @param int|string $storeId A store view id, or '' for every store view.
     * @return int|null
     */
    public function storeId(int|string $storeId): ?int
    {
        return $storeId !== '' && (int) $storeId > 0 ? (int) $storeId : null;
    }

    /**
     * Restrict a select to one store view, or leave it alone when unscoped.
     *
     * @param Select $select
     * @param string $column Qualified column, such as `o.store_id`.
     * @param int|string $storeId
     * @return void
     */
    public function filterSelect(Select $select, string $column, int|string $storeId): void
    {
        $id = $this->storeId($storeId);
        if ($id !== null) {
            $select->where($column . ' = ?', $id);
        }
    }

    /**
     * Restrict a collection's `store_id` to one store view, or leave it alone when unscoped.
     *
     * @param AbstractDb $collection
     * @param int|string $storeId
     * @return void
     */
    public function filterCollection(AbstractDb $collection, int|string $storeId): void
    {
        $id = $this->storeId($storeId);
        if ($id !== null) {
            $collection->addFieldToFilter('store_id', $id);
        }
    }
}
