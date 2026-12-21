<?php

declare(strict_types=1);

namespace Nebula\Theme\Api\V1;

use Magento\Catalog\Model\ResourceModel\Product\Collection;

/**
 * Lets another package own a filter on the admin product grid.
 *
 * The provider filters through `addAttributeToFilter` and `addFieldToFilter`, which only speak
 * attributes and columns of the product row. "Out of stock for every product type" is neither: it
 * lives in the stock item (or the salable stock index) and a quantity range misses a product set to
 * out of stock by hand with a quantity above zero. A module that needs such a filter, and a badge
 * count that equals the grid rows by construction, claims the filter field here and applies it to
 * the collection itself.
 *
 * Chosen over a collection event because a handler is bound to a field name: it can only act on
 * a filter the grid declares and the request carries, and two modules cannot step on each other's
 * filters by accident. The column still has to be declared in the grid definition, since only
 * declared columns reach the provider.
 *
 * Without a binding nothing changes.
 */
interface ProductGridFilterInterface
{
    /**
     * Whether this handler owns a filter field.
     *
     * Asked per request field, in binding order, before the provider's own handling. The field is
     * the request key as sent, so a range arrives as `<column>_from` and `<column>_to`.
     * The first handler to claim a field wins.
     */
    public function handlesFilter(string $field): bool;

    /**
     * Apply a filter this handler claimed.
     *
     * Only called for fields `handlesFilter()` returned true for, and never with an empty value.
     */
    public function applyFilter(Collection $collection, string $field, mixed $value): void;
}
