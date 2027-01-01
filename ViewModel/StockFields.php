<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Theme\Model\Product\SourceItemRows;

/**
 * ViewModel for the `stock_fields` snippet. Resolves the product's
 * current stock item + config defaults for advanced-inventory fields.
 */
class StockFields implements ArgumentInterface
{
    public function __construct(
        private readonly StockRegistryInterface $stockRegistry,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly SourceItemRows $sourceItemRows,
        private readonly FieldAclGuard $fieldAclGuard
    ) {
    }

    /**
     * @return bool whether the current role may change stock
     */
    public function canEdit(): bool
    {
        return $this->fieldAclGuard->isEditable('qty');
    }

    public function getStockItem(?int $productId): ?StockItemInterface
    {
        if (!$productId) {
            return null;
        }

        return $this->stockRegistry->getStockItem($productId);
    }

    public function getConfigValue(string $path): string
    {
        return (string) $this->scopeConfig->getValue($path);
    }

    /**
     * The product's stock per source, where core's form shows its Sources panel instead of one quantity.
     *
     * @param string $typeId
     * @param string|null $sku Null for a product not saved yet.
     * @return list<array<string, mixed>>|null Null where the single quantity and stock status apply.
     */
    public function getSourceRows(string $typeId, ?string $sku): ?array
    {
        if (!$this->sourceItemRows->isPerSource($typeId)) {
            return null;
        }

        return $sku === null ? $this->sourceItemRows->forNewProduct() : $this->sourceItemRows->forSku($sku);
    }

    /**
     * The per-source panel's state: its rows, every source it can assign, and the threshold a new row starts with.
     *
     * @param list<array<string, mixed>> $rows from getSourceRows()
     * @return array<string, mixed>
     */
    public function getSourcePanelConfig(array $rows): array
    {
        $selectable = $this->sourceItemRows->selectableSources();
        $names = array_column($selectable, 'name', 'code');

        return [
            'assigned' => array_map(static fn (array $row): array => [
                'source_code' => (string) $row['source_code'],
                'name' => (string) ($row['name'] ?? $names[$row['source_code']] ?? $row['source_code']),
                'quantity' => (float) ($row['quantity'] ?? 0),
                'status' => (int) ($row['status'] ?? 1),
                'notify_stock_qty' => $row['notify_stock_qty'] ?? null,
                'notify_use_default' => (string) ($row['notify_stock_qty_use_default'] ?? '1') === '1',
            ], $rows),
            'selectable' => $selectable,
            'notifyDefault' => $this->sourceItemRows->notifyDefault(),
        ];
    }
}
