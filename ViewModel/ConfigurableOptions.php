<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as ProductAttributeCollectionFactory;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Form\Model\Field\PriceValue;
use Nebula\Theme\Model\Product\SuperAttributeStoreLabels;

/**
 * ViewModel for the `configurable_options` snippet: everything the variations editor needs, in the
 * shape `nebulaConfigurableEditor` reads.
 */
class ConfigurableOptions implements ArgumentInterface
{
    public function __construct(
        private readonly Configurable $configurableType,
        private readonly ProductAttributeCollectionFactory $productAttributeCollectionFactory,
        private readonly ProductThumbnailResolver $thumbnailResolver,
        private readonly SuperAttributeStoreLabels $storeLabels,
        private readonly FieldAclGuard $fieldAclGuard
    ) {
    }

    /**
     * @return bool whether the current role may set the quantity of a new variation
     */
    public function canEditStock(): bool
    {
        return $this->fieldAclGuard->isEditable('qty');
    }

    /**
     * Every attribute core lets a configurable use (`Configurable::canUseAttribute()`), not only
     * those in the product's set. Core adds a chosen attribute to the set on save
     * (`VariationHandler::prepareAttributeSet()`), so `inSet` is information, not a limit.
     *
     * @param int $attributeSetId
     * @return list<array<string, mixed>> Each entry: id, code, label, inSet, and options as value/label pairs.
     */
    public function getAvailableAttributes(int $attributeSetId): array
    {
        $inSet = [];
        $setCollection = $this->productAttributeCollectionFactory->create();
        $setCollection->setAttributeSetFilter($attributeSetId);
        foreach ($setCollection as $attr) {
            $inSet[(string) $attr->getId()] = true;
        }

        $collection = $this->productAttributeCollectionFactory->create();
        $collection->addFieldToFilter('is_global', 1)
            ->addFieldToFilter('frontend_input', 'select')
            ->addFieldToFilter('is_user_defined', 1)
            ->addFieldToFilter('is_visible', 1)
            ->setOrder('frontend_label', 'ASC');

        $available = [];
        foreach ($collection as $attr) {
            // An attribute whose source model no longer exists is a fact of life on a real install:
            // a module is removed and its eav_attribute row stays. It costs that one attribute, not
            // the whole editor.
            try {
                $source = $attr->getSource();
                $allOptions = $source?->getAllOptions(false) ?? [];
            } catch (\Throwable) {
                continue;
            }

            $options = [];
            foreach ($allOptions as $opt) {
                if (!is_array($opt['value'] ?? null) && (string) ($opt['value'] ?? '') !== '') {
                    $options[] = ['value' => (string) $opt['value'], 'label' => (string) $opt['label']];
                }
            }
            if ($options === []) {
                continue;
            }

            $id = (string) $attr->getId();
            $available[] = [
                'id' => $id,
                'code' => (string) $attr->getAttributeCode(),
                'label' => (string) $attr->getFrontendLabel(),
                'inSet' => isset($inSet[$id]),
                'options' => $options,
            ];
        }

        return $available;
    }

    /**
     * The editor's whole config for one product.
     *
     * @param Product $entity
     * @return array<string, mixed>
     */
    public function getEditorConfig(Product $entity): array
    {
        $attributeSetId = (int) $entity->getAttributeSetId();
        $selected = $entity->getId() ? $this->getSelectedAttributes($entity) : [];

        return [
            'attributes' => $this->getAvailableAttributes($attributeSetId),
            'selected' => $selected,
            'children' => $entity->getId() ? $this->getChildren($entity, $selected) : [],
            'attributeSetId' => $attributeSetId,
            'isStoreView' => (int) $entity->getStoreId() !== 0,
            'parentSku' => (string) $entity->getSku(),
            'parentName' => (string) $entity->getName(),
            'parentPrice' => PriceValue::format($entity->getData('price')),
            'parentWeight' => $this->decimal($entity->getData('weight')),
            'canEditPrice' => $this->fieldAclGuard->isEditable('price'),
        ];
    }

    /**
     * @param Product $entity
     * @return list<array<string, mixed>> Each entry: id, code, label, defaultLabel, position, values, useDefault.
     */
    public function getSelectedAttributes(Product $entity): array
    {
        $storeId = (int) $entity->getStoreId();
        // Core resolves a store view with no label row of its own to the default row's use_default (0),
        // so "follows the default" is read from the label table instead.
        $labels = $storeId !== 0 ? $this->storeLabels->forProduct($entity, $storeId) : [];

        $selected = [];
        foreach ($this->configurableType->getConfigurableAttributesAsArray($entity) as $attribute) {
            $values = [];
            foreach ((array) ($attribute['values'] ?? []) as $value) {
                $values[] = (string) $value['value_index'];
            }
            $attributeId = (int) $attribute['attribute_id'];
            $default = (string) ($labels[$attributeId]['default'] ?? $attribute['label'] ?? $attribute['frontend_label'] ?? '');
            $own = $labels[$attributeId]['store'] ?? null;
            $selected[] = [
                'id' => (string) $attributeId,
                'code' => (string) $attribute['attribute_code'],
                'label' => $storeId !== 0 ? ($own ?? $default) : $default,
                'defaultLabel' => $default,
                'position' => (int) $attribute['position'],
                'values' => $values,
                'useDefault' => $own === null,
            ];
        }
        usort($selected, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);

        return $selected;
    }

    /**
     * The linked children with the fields the table edits, stock quantity joined in one query.
     *
     * @param Product $entity
     * @param list<array{id: string, code: string}> $selected
     * @return list<array<string, mixed>>
     */
    public function getChildren(Product $entity, array $selected): array
    {
        $codes = array_column($selected, 'code', 'id');
        $collection = $this->configurableType->getUsedProductCollection($entity);
        $collection->addAttributeToSelect(array_merge(['name', 'price', 'status', 'weight', 'thumbnail'], $codes))
            ->joinField('qty', 'cataloginventory_stock_item', 'qty', 'product_id=entity_id', '{{table}}.stock_id=1', 'left');

        $children = [];
        foreach ($collection as $child) {
            $values = [];
            foreach ($codes as $attributeId => $code) {
                $values[(string) $attributeId] = (string) $child->getData($code);
            }
            $children[] = [
                'id' => (int) $child->getId(),
                'sku' => (string) $child->getSku(),
                'name' => (string) $child->getName(),
                'price' => PriceValue::format($child->getData('price')),
                'qty' => $this->decimal($child->getData('qty')) ?: '0',
                'weight' => $this->decimal($child->getData('weight')),
                'status' => (int) $child->getStatus(),
                'thumbnail' => $this->thumbnailResolver->resolve($child, 40),
                'values' => $values,
            ];
        }

        return $children;
    }

    /**
     * A stored decimal as the editor shows it; a missing value stays empty rather than becoming 0.
     *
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
