<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product;

use Magento\Catalog\Model\Product\Type as ProductType;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as AttributeCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Nebula\Form\Model\Field\PriceValue;
use Nebula\Theme\ViewModel\ProductThumbnailResolver;

/**
 * Products that can be linked to a configurable by hand: simple or virtual, with a value for every
 * attribute the configurable varies on, which core requires of a child.
 */
class ConfigurableCandidates
{
    public const MAX_RESULTS = 20;

    public function __construct(
        private readonly ProductCollectionFactory $productCollectionFactory,
        private readonly AttributeCollectionFactory $attributeCollectionFactory,
        private readonly Configurable $configurableType,
        private readonly ProductThumbnailResolver $thumbnailResolver
    ) {
    }

    /**
     * @param list<int> $attributeIds The configurable's attributes; ids a configurable cannot use are ignored.
     * @param string $query Matched against name and SKU.
     * @param list<int> $excludeIds Products already linked, and the configurable itself.
     * @return list<array<string, mixed>>
     */
    public function search(array $attributeIds, string $query, array $excludeIds): array
    {
        $codes = $this->usableCodes($attributeIds);
        if ($codes === [] || count($codes) !== count(array_unique($attributeIds))) {
            return [];
        }

        $collection = $this->productCollectionFactory->create();
        $collection->addAttributeToSelect(array_merge(['name', 'price', 'status', 'weight', 'thumbnail'], $codes))
            ->addAttributeToFilter('type_id', ['in' => [ProductType::TYPE_SIMPLE, ProductType::TYPE_VIRTUAL]])
            ->joinField('qty', 'cataloginventory_stock_item', 'qty', 'product_id=entity_id', '{{table}}.stock_id=1', 'left')
            ->setPageSize(self::MAX_RESULTS)
            ->setCurPage(1);
        foreach ($codes as $code) {
            $collection->addAttributeToFilter($code, ['notnull' => true]);
        }
        if ($excludeIds !== []) {
            $collection->addAttributeToFilter('entity_id', ['nin' => $excludeIds]);
        }
        $query = trim($query);
        if ($query !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query) . '%';
            $collection->addAttributeToFilter([
                ['attribute' => 'name', 'like' => $like],
                ['attribute' => 'sku', 'like' => $like],
            ]);
        }

        $rows = [];
        foreach ($collection as $product) {
            $values = [];
            foreach ($codes as $attributeId => $code) {
                $values[(string) $attributeId] = (string) $product->getData($code);
            }
            $rows[] = [
                'id' => (int) $product->getId(),
                'sku' => (string) $product->getSku(),
                'name' => (string) $product->getName(),
                'price' => PriceValue::format($product->getData('price')),
                'qty' => $this->decimal($product->getData('qty')) ?: '0',
                'weight' => $this->decimal($product->getData('weight')),
                'status' => (int) $product->getData('status'),
                'thumbnail' => $this->thumbnailResolver->resolve($product, 40),
                'values' => $values,
            ];
        }

        return $rows;
    }

    /**
     * @param list<int> $attributeIds
     * @return array<int, string> attribute id => code, for the ids a configurable can use
     */
    private function usableCodes(array $attributeIds): array
    {
        if ($attributeIds === []) {
            return [];
        }

        $collection = $this->attributeCollectionFactory->create();
        $collection->addFieldToFilter('main_table.attribute_id', ['in' => $attributeIds]);

        $codes = [];
        foreach ($collection as $attribute) {
            if ($attribute instanceof Attribute && $this->configurableType->canUseAttribute($attribute)) {
                $codes[(int) $attribute->getId()] = (string) $attribute->getAttributeCode();
            }
        }

        return $codes;
    }

    /**
     * @param mixed $value
     * @return string
     */
    private function decimal(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return (string) (float) $value;
    }
}
