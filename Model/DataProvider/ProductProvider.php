<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Store\Model\Store;
use Psr\Log\LoggerInterface;
use Nebula\Component\Api\V1\GridDataProviderInterface;
use Nebula\Theme\Api\V1\ProductGridFilterInterface;
use Nebula\Grid\Model\DataProvider\GridRequestApplier;
use Nebula\Theme\Model\OptionSource\CategoryPathOptions;
use Nebula\Theme\Model\Product\CategoryNameMap;

/**
 * Grid data provider for the admin product listing (EAV-aware).
 */
class ProductProvider implements GridDataProviderInterface
{
    /**
     * Column the category filter and the Categories cell share. It is not a
     * product attribute and not a column on `catalog_product_entity`, which is
     * why it is taken out of the generic filter loop rather than handled in it.
     *
     * @var string
     */
    private const CATEGORY_FIELD = 'category_id';

    /**
     * Category names a cell shows before it collapses the rest into a count. A
     * product can be in twenty categories, and one such row would otherwise set
     * the height of the whole page.
     *
     * @var int
     */
    private const CATEGORY_CELL_LIMIT = 3;

    /**
     * @param \Magento\Catalog\Model\ResourceModel\Product\CollectionFactory $collectionFactory
     * @param \Magento\Catalog\Model\Product\Attribute\Source\Status $statusSource
     * @param \Magento\Catalog\Model\Product\Visibility $visibilitySource
     * @param \Magento\Catalog\Helper\Image $imageHelper
     * @param \Magento\Eav\Model\Config $eavConfig
     * @param \Nebula\Grid\Model\DataProvider\GridRequestApplier $applier
     * @param \Nebula\Theme\Model\Product\CategoryNameMap $categoryNames
     * @param \Nebula\Theme\Model\OptionSource\CategoryPathOptions $categoryTree
     * @param \Psr\Log\LoggerInterface $logger
     * @param ProductGridFilterInterface[] $filterHandlers Packages owning a filter field.
     *        See ProductGridFilterInterface.
     */
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly Status $statusSource,
        private readonly Visibility $visibilitySource,
        private readonly ImageHelper $imageHelper,
        private readonly EavConfig $eavConfig,
        private readonly GridRequestApplier $applier,
        private readonly CategoryNameMap $categoryNames,
        private readonly CategoryPathOptions $categoryTree,
        private readonly LoggerInterface $logger,
        private readonly array $filterHandlers = []
    ) {
    }

    /**
     * Fetch product rows and total count for the given grid definition/request.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array{items: array<int, array<string, mixed>>, totalCount: int}
     */
    public function getData(array $config, array $params = []): array
    {
        $collection = $this->collectionFactory->create();
        $collection->setStoreId(Store::DEFAULT_STORE_ID);

        $attributes = $config['attributes']
            ?? ['name', 'sku', 'price', 'status', 'visibility', 'type_id', 'thumbnail'];
        foreach ($attributes as $attr) {
            $collection->addAttributeToSelect($attr);
        }

        $collection->joinField(
            'qty',
            'cataloginventory_stock_item',
            'qty',
            'product_id=entity_id',
            null,
            'left'
        );

        // Search
        $search = $params['search'] ?? '';
        if (!empty($search)) {
            $searchFields = [];
            foreach ($config['columns'] ?? [] as $key => $col) {
                if (!empty($col['searchable'])) {
                    $searchFields[] = $key;
                }
            }

            if (!empty($searchFields)) {
                $conditions = [];
                foreach ($searchFields as $field) {
                    if (in_array($field, ['name', 'sku'])) {
                        $conditions[] = ['attribute' => $field, 'like' => '%' . $search . '%'];
                    }
                }
                if (!empty($conditions)) {
                    $collection->addAttributeToFilter($conditions);
                }
            }
        }

        // Filters. Only the ones a column accounts for: the applier owns that
        // guarantee, and this loop used to derive a DB identifier straight from
        // the request, so `?filters[created_at]=x` filtered a column the grid
        // does not declare.
        $columns = $config['columns'] ?? [];
        $filters = $this->applier->declaredFilters($params, $columns);
        $processedRanges = [];

        // Out of the loop entirely: the assignment lives in
        // `catalog_category_product`, so there is no attribute and no column to
        // filter, and falling through to addFieldToFilter('category_id') is an
        // unknown-column error rather than an empty grid.
        $categoryId = $this->takeCategoryFilter($filters);
        if ($categoryId !== null) {
            // The category AND everything under it. A merchant filtering for
            // Women means the 1,012 products in its subtree, not the zero
            // assigned to the container itself — and on the Luma data Magento's
            // own anchor-aware filter answers zero there too, because Men and
            // Women are non-anchor. Still one WHERE clause: the ids come from
            // the tree the filter dropdown has already walked, and
            // addCategoriesFilter is a subquery, so nothing here can duplicate
            // a row or need a GROUP BY.
            $collection->addCategoriesFilter(['in' => $this->categoryTree->getSubtreeIds($categoryId)]);
        }

        foreach ($filters as $field => $value) {
            if ($value === '' || $value === null) {
                continue;
            }

            if ($this->applyHandledFilter($collection, $field, $value)) {
                continue;
            }

            // Range filters: field_from / field_to
            $baseField = preg_replace('/_(from|to)$/', '', $field);
            if ($baseField !== $field && isset($columns[$baseField])) {
                if (in_array($baseField, $processedRanges, true)) {
                    continue;
                }
                $processedRanges[] = $baseField;
                $condition = [];
                $from = $filters[$baseField . '_from'] ?? '';
                $to = $filters[$baseField . '_to'] ?? '';
                if ($from !== '' && $from !== null) {
                    $condition['from'] = $from;
                }
                if ($to !== '' && $to !== null) {
                    $condition['to'] = $to;
                }
                if (!empty($condition)) {
                    if ($this->isEavAttribute($baseField)) {
                        $collection->addAttributeToFilter($baseField, $condition);
                    } else {
                        $collection->addFieldToFilter($baseField, $condition);
                    }
                }
                continue;
            }

            $filterType = $columns[$field]['filter'] ?? 'text';
            if ($filterType === 'select') {
                if ($this->isEavAttribute($field)) {
                    $collection->addAttributeToFilter($field, $value);
                } else {
                    $collection->addFieldToFilter($field, $value);
                }
            } else {
                if ($this->isEavAttribute($field)) {
                    $collection->addAttributeToFilter($field, ['like' => '%' . $value . '%']);
                } else {
                    $collection->addFieldToFilter($field, ['like' => '%' . $value . '%']);
                }
            }
        }

        // Sort — only by a declared column, never an arbitrary request field.
        $sort = $params['sort'] ?? '';
        $sortDir = $params['sortDir'] ?? 'asc';
        if ($sort !== '' && isset($columns[$sort])) {
            $collection->setOrder($sort, strtoupper($sortDir) === 'DESC' ? 'DESC' : 'ASC');
        }

        // Pagination
        $this->applier->applyPaging($collection, $params);

        // A filter the collection cannot express reaches the database as bad
        // SQL. CollectionProvider degrades to an empty grid and a log line for
        // exactly this; without the same treatment here the whole admin page
        // dies instead of one grid coming back empty.
        try {
            $items = [];
            $productIds = [];

            foreach ($collection as $product) {
                $data = $product->getData();
                $data['status_label'] = $this->statusSource->getOptionText((string) ($data['status'] ?? 0));
                // Visibility::getOptionText is typed as int while Status is string —
                // Magento's source-model param shapes differ across modules.
                $data['visibility_label'] = $this->visibilitySource->getOptionText((int) ($data['visibility'] ?? 0));
                $data['thumbnail'] = $this->imageHelper->init($product, 'product_listing_thumbnail')
                    ->setImageFile($product->getThumbnail())
                    ->getUrl();
                $items[] = $data;
                $productIds[] = (int) ($data['entity_id'] ?? 0);
            }

            return [
                'items' => $this->addCategoryNames($items, $productIds, $columns),
                'totalCount' => $collection->getSize(),
            ];
        } catch (\Throwable $e) {
            $this->logger->error(sprintf(
                'Nebula ProductProvider failed to fetch the product grid: %s',
                $e->getMessage()
            ));

            return [
                'items' => [],
                'totalCount' => 0,
                'error' => true,
            ];
        }
    }

    /**
     * Give the bound filter handlers first refusal on a filter field.
     *
     * @param \Magento\Catalog\Model\ResourceModel\Product\Collection $collection
     * @param string $field
     * @param mixed $value
     * @return bool Whether a handler claimed the field.
     */
    private function applyHandledFilter(Collection $collection, string $field, mixed $value): bool
    {
        foreach ($this->filterHandlers as $handler) {
            if ($handler->handlesFilter($field)) {
                $handler->applyFilter($collection, $field, $value);

                return true;
            }
        }

        return false;
    }

    /**
     * Take the category filter out of the request, if the grid declares it.
     *
     * Anything that is not a positive integer is dropped rather than passed on:
     * the value reaches a subquery, and "not a category id" is not a filter
     * that can mean anything.
     *
     * @param array<string, mixed> $filters Modified in place.
     * @return int|null
     */
    private function takeCategoryFilter(array &$filters): ?int
    {
        $value = $filters[self::CATEGORY_FIELD] ?? null;
        unset($filters[self::CATEGORY_FIELD]);

        if (!is_scalar($value) || !ctype_digit((string) $value) || (int) $value < 1) {
            return null;
        }

        return (int) $value;
    }

    /**
     * Fill the Categories cell for a page of rows, in one query.
     *
     * Skipped entirely when the grid does not declare the column, so a
     * definition that drops it pays nothing for it.
     *
     * @param array<int, array<string, mixed>> $items
     * @param array<int, int> $productIds
     * @param array<string, mixed> $columns
     * @return array<int, array<string, mixed>>
     */
    private function addCategoryNames(array $items, array $productIds, array $columns): array
    {
        if (!isset($columns[self::CATEGORY_FIELD]) || $items === []) {
            return $items;
        }

        $namesByProduct = $this->categoryNames->forProducts($productIds);

        foreach ($items as $index => $item) {
            $names = $namesByProduct[(int) ($item['entity_id'] ?? 0)] ?? [];
            $shown = array_slice($names, 0, self::CATEGORY_CELL_LIMIT);
            $hidden = count($names) - count($shown);

            // Left empty when the product is in no category, so the column's
            // `emptyText` speaks instead of a blank cell.
            $items[$index][self::CATEGORY_FIELD] = $shown === []
                ? ''
                : implode(', ', $shown) . ($hidden > 0 ? ' +' . $hidden : '');
        }

        return $items;
    }

    /**
     * Whether the given field is a catalog_product EAV attribute.
     *
     * @param string $field
     * @return bool
     */
    private function isEavAttribute(string $field): bool
    {
        $attr = $this->eavConfig->getAttribute('catalog_product', $field);

        return $attr !== false && $attr->getId() !== null;
    }
}
