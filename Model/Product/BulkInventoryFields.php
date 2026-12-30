<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product;

use Magento\CatalogInventory\Model\Source\Backorders;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use Nebula\Form\Model\Field\FieldAclGuard;

/**
 * The Advanced Inventory fields of the bulk Update Attributes screen (#332), and the one list both
 * the form and the save controller read, so a field the form does not offer cannot be posted either.
 *
 * The set and its order are core's bulk inventory tab. Under MSI, three fields (Qty, Notify for
 * Quantity Below, Stock Availability) exist only in single-source mode, because with several sources
 * they belong to each source, not to the product; without MSI, core shows all eleven.
 *
 * Field level ACL holds here as on the attribute path: a field protected by a resource the admin lacks
 * (all of them under `Nebula_Roles::product_inventory`) is neither offered nor accepted.
 */
class BulkInventoryFields
{
    public const MSI_MODULE = 'Magento_InventoryCatalog';

    private const CONFIG_PREFIX = 'cataloginventory/item_options/';

    /**
     * @var array<string, array{label: string, input: string, useConfig: ?string, singleSourceOnly: bool}>
     */
    private const FIELDS = [
        'manage_stock' => ['label' => 'Manage Stock', 'input' => 'boolean', 'useConfig' => 'use_config_manage_stock', 'singleSourceOnly' => false],
        'qty' => ['label' => 'Qty', 'input' => 'number', 'useConfig' => null, 'singleSourceOnly' => true],
        'min_qty' => ['label' => 'Out-of-Stock Threshold', 'input' => 'number', 'useConfig' => 'use_config_min_qty', 'singleSourceOnly' => false],
        'min_sale_qty' => ['label' => 'Minimum Qty Allowed in Shopping Cart', 'input' => 'number', 'useConfig' => 'use_config_min_sale_qty', 'singleSourceOnly' => false],
        'max_sale_qty' => ['label' => 'Maximum Qty Allowed in Shopping Cart', 'input' => 'number', 'useConfig' => 'use_config_max_sale_qty', 'singleSourceOnly' => false],
        'is_qty_decimal' => ['label' => 'Qty Uses Decimals', 'input' => 'boolean', 'useConfig' => null, 'singleSourceOnly' => false],
        'backorders' => ['label' => 'Backorders', 'input' => 'backorders', 'useConfig' => 'use_config_backorders', 'singleSourceOnly' => false],
        'notify_stock_qty' => ['label' => 'Notify for Quantity Below', 'input' => 'number', 'useConfig' => 'use_config_notify_stock_qty', 'singleSourceOnly' => true],
        'enable_qty_increments' => ['label' => 'Enable Qty Increments', 'input' => 'boolean', 'useConfig' => 'use_config_enable_qty_inc', 'singleSourceOnly' => false],
        'qty_increments' => ['label' => 'Qty Increments', 'input' => 'number', 'useConfig' => 'use_config_qty_increments', 'singleSourceOnly' => false],
        'is_in_stock' => ['label' => 'Stock Availability', 'input' => 'stock', 'useConfig' => null, 'singleSourceOnly' => true],
    ];

    public function __construct(
        private readonly ModuleManager $moduleManager,
        private readonly ObjectManagerInterface $objectManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Backorders $backorders,
        private readonly FieldAclGuard $fieldAclGuard
    ) {
    }

    /**
     * Whether MSI's inventory handling is active, which decides both the field set and the save path.
     *
     * @return bool
     */
    public function usesMsi(): bool
    {
        return $this->moduleManager->isEnabled(self::MSI_MODULE);
    }

    /**
     * The offered fields in core's order, each with its choices and the store default "Use Config" stands for.
     *
     * @return array<string, array{label: string, input: string, useConfig: ?string, options: array<string, string>, configDefault: string}>
     */
    public function all(): array
    {
        $singleSource = !$this->usesMsi()
            || $this->objectManager->get(\Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface::class)->execute();

        $fields = [];
        foreach (self::FIELDS as $code => $field) {
            if (($field['singleSourceOnly'] && !$singleSource) || !$this->fieldAclGuard->isEditable($code)) {
                continue;
            }
            $fields[$code] = [
                'label' => (string) __($field['label']),
                'input' => $field['input'],
                'useConfig' => $field['useConfig'],
                'options' => $this->options($field['input']),
                'configDefault' => $field['useConfig'] === null ? '' : $this->configDefault($code),
            ];
        }

        return $fields;
    }

    /**
     * The stock item data a request asks for: ticked fields only, each either its value or its "Use Config" flag.
     *
     * An unticked field is left alone whatever else was posted, because the toggle is the contract. A ticked
     * field with "Use Config" on writes only the flag; one without writes the value and clears the flag, as
     * core's mass update does.
     *
     * @param array<string, mixed> $posted the `inventory` request array
     * @param array<string, mixed> $toggles the `toggle_inventory` request array
     * @return array<string, int|float|string>
     * @throws LocalizedException when a ticked field carries no usable value, or one the admin may not change
     */
    public function collect(array $posted, array $toggles): array
    {
        $offered = $this->all();
        $data = [];
        foreach ($toggles as $code => $ticked) {
            $code = (string) $code;
            if (!$ticked) {
                continue;
            }
            if (isset(self::FIELDS[$code]) && !$this->fieldAclGuard->isEditable($code)) {
                throw new LocalizedException(
                    __('You do not have permission to change "%1".', __(self::FIELDS[$code]['label']))
                );
            }
            if (!isset($offered[$code])) {
                continue;
            }
            $field = $offered[$code];
            if ($field['useConfig'] !== null && !empty($posted[$field['useConfig']])) {
                $data[$field['useConfig']] = 1;
                continue;
            }
            $data[$code] = $this->value($field, $posted[$code] ?? null);
            if ($field['useConfig'] !== null) {
                $data[$field['useConfig']] = 0;
            }
        }

        return $data;
    }

    /**
     * @param array{label: string, input: string, options: array<string, string>} $field
     * @param mixed $value
     * @return int|float
     * @throws LocalizedException
     */
    private function value(array $field, mixed $value): int|float
    {
        if ($field['input'] === 'number') {
            if (!is_numeric($value) || !is_finite((float) $value)) {
                throw new LocalizedException(__('Enter a number for "%1".', $field['label']));
            }

            return (float) $value;
        }
        if (!is_scalar($value) || !array_key_exists((string) $value, $field['options'])) {
            throw new LocalizedException(__('Choose a value for "%1".', $field['label']));
        }

        return (int) $value;
    }

    /**
     * @param string $input
     * @return array<string, string>
     */
    private function options(string $input): array
    {
        return match ($input) {
            'boolean' => ['1' => (string) __('Yes'), '0' => (string) __('No')],
            'stock' => ['1' => (string) __('In Stock'), '0' => (string) __('Out of Stock')],
            'backorders' => array_column(
                array_map(
                    static fn (array $option): array => ['value' => (string) $option['value'], 'label' => (string) $option['label']],
                    $this->backorders->toOptionArray()
                ),
                'label',
                'value'
            ),
            default => [],
        };
    }

    /**
     * @param string $code
     * @return string
     */
    private function configDefault(string $code): string
    {
        $value = (string) $this->scopeConfig->getValue(self::CONFIG_PREFIX . $code);

        // Minimum Qty in Cart can be set per customer group, which stores a serialized list rather than one number.
        return $code === 'min_sale_qty' && !is_numeric($value) ? '1' : $value;
    }
}
