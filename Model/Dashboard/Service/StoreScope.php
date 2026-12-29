<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard\Service;

use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The store filter every dashboard provider shares.
 *
 * A scope is null for every store view, one store view id, or a list of them. '' and 0 also mean
 * every store view. An empty list, such as a website without store views, matches nothing.
 */
class StoreScope
{
    /** Matches no row: store ids are unsigned, and a deleted store leaves NULL. */
    private const NO_STORE = -1;

    public function __construct(private readonly StoreManagerInterface $storeManager)
    {
    }

    /**
     * The store view ids to filter on, or null for every store view.
     *
     * @param int|string|array<int|string>|null $storeIds
     * @return list<int>|null
     * @throws NoSuchEntityException When an id is not a store view of this shop.
     */
    public function storeIds(int|string|array|null $storeIds): ?array
    {
        if (in_array($storeIds, [null, '', 0, '0'], true)) {
            return null;
        }

        $known = $this->storeManager->getStores();
        $ids = [];
        foreach ((array) $storeIds as $id) {
            // A cast would turn "2abc" into store 2 and "abc" into every store view.
            $valid = filter_var($id, FILTER_VALIDATE_INT);
            if ($valid === false || !isset($known[$valid])) {
                throw new NoSuchEntityException(__('The store view does not exist.'));
            }
            $ids[$valid] = $valid;
        }

        return array_values($ids);
    }

    /**
     * Restrict a select to the scope, or leave it alone for every store view.
     *
     * @param Select $select
     * @param string $column Qualified column, such as `o.store_id`.
     * @param int|string|array<int|string>|null $storeIds
     * @return void
     * @throws NoSuchEntityException
     */
    public function filterSelect(Select $select, string $column, int|string|array|null $storeIds): void
    {
        $ids = $this->storeIds($storeIds);
        if ($ids !== null) {
            $select->where($column . ' IN (?)', $ids ?: [self::NO_STORE]);
        }
    }

    /**
     * Restrict a collection's `store_id` to the scope, or leave it alone for every store view.
     *
     * @param AbstractDb $collection
     * @param int|string|array<int|string>|null $storeIds
     * @return void
     * @throws NoSuchEntityException
     */
    public function filterCollection(AbstractDb $collection, int|string|array|null $storeIds): void
    {
        $ids = $this->storeIds($storeIds);
        if ($ids !== null) {
            $collection->addFieldToFilter('store_id', ['in' => $ids ?: [self::NO_STORE]]);
        }
    }
}
