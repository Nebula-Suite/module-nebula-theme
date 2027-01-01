<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\FormTabs;

use Magento\Catalog\Model\Locator\LocatorInterface;
use Magento\Catalog\Model\Product;
use Psr\Log\LoggerInterface;
use Throwable;
use UnexpectedValueException;

/**
 * Divides the product form tabs of other modules into those Nebula shows as sections and those it only names.
 *
 * All tabs of one module go together, because one save plugin reads them together: when a value in any of
 * them cannot be posted as core's form posts it, none is shown. Nothing is posted for such a module, so its
 * save plugin sees what it sees without this class.
 */
class ModuleTabs
{
    /** Product data Nebula's own sections post. */
    private const OWN_PRODUCT_DATA = [
        'stock_data',
        'quantity_and_stock_status',
        'website_ids',
        'category_ids',
        'options',
        'media_gallery',
        'tier_price',
        'attribute_set_id',
        'type_id',
    ];

    /** Form data besides `product` that Nebula's own sections post. */
    private const OWN_FORM_DATA = [
        'links',
        'bundle_options',
        'bundle_selections',
        'downloadable',
        'configurable-matrix',
        'associated_product_ids',
        'sources',
        'use_default',
        'config',
    ];

    /** @var array{tabs: \Nebula\Theme\Model\Product\FormTabs\ModuleTab[], carried: array<string, string>}|null */
    private ?array $result = null;

    /**
     * @param \Nebula\Theme\Model\Product\FormTabs\UnrenderedFieldsets $unrenderedFieldsets
     * @param \Nebula\Theme\Model\Product\FormTabs\FormReader $formReader
     * @param \Nebula\Theme\Model\Product\FormTabs\TabParser $tabParser
     * @param \Nebula\Theme\Model\Product\FormTabs\PostedValue $postedValue
     * @param \Magento\Catalog\Model\Locator\LocatorInterface $locator
     * @param \Psr\Log\LoggerInterface $logger
     */
    public function __construct(
        private readonly UnrenderedFieldsets $unrenderedFieldsets,
        private readonly FormReader $formReader,
        private readonly TabParser $tabParser,
        private readonly PostedValue $postedValue,
        private readonly LocatorInterface $locator,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @return \Nebula\Theme\Model\Product\FormTabs\ModuleTab[] Every tab of another module. One without fields is only named.
     */
    public function tabs(): array
    {
        return $this->result()['tabs'];
    }

    /**
     * @return array<string, string> Value by field name that the form posts unseen, as core's form does.
     */
    public function carried(): array
    {
        return $this->result()['carried'];
    }

    /**
     * @return array{tabs: \Nebula\Theme\Model\Product\FormTabs\ModuleTab[], carried: array<string, string>}
     */
    private function result(): array
    {
        return $this->result ??= $this->build($this->unrenderedFieldsets->list());
    }

    /**
     * @param \Nebula\Theme\Model\Product\FormTabs\Fieldset[] $fieldsets
     * @return array{tabs: \Nebula\Theme\Model\Product\FormTabs\ModuleTab[], carried: array<string, string>}
     */
    private function build(array $fieldsets): array
    {
        if ($fieldsets === []) {
            return ['tabs' => [], 'carried' => []];
        }
        $attributeCodes = [];
        try {
            $product = $this->locator->getProduct();
            $attributeCodes = $product instanceof Product ? $this->visibleAttributes($product) : [];
            $form = $product instanceof Product ? $this->formReader->read($product, $attributeCodes) : null;
        } catch (Throwable $exception) {
            $this->logger->warning('Product form tabs of other modules could not be read: ' . $exception->getMessage());
            $form = null;
        }

        $byModule = [];
        foreach ($fieldsets as $fieldset) {
            $byModule[$fieldset->module][] = $fieldset;
        }
        $tabs = [];
        $carried = [];
        foreach ($byModule as $module => $ofModule) {
            $shown = $form === null ? null : $this->show((string) $module, $ofModule, $form, $attributeCodes);
            $tabs = [...$tabs, ...($shown['tabs'] ?? array_map($this->named(...), $ofModule))];
            $carried += $shown['carried'] ?? [];
        }

        return ['tabs' => $tabs, 'carried' => $carried];
    }

    /**
     * @param string $module
     * @param \Nebula\Theme\Model\Product\FormTabs\Fieldset[] $fieldsets
     * @param \Nebula\Theme\Model\Product\FormTabs\ModuleForm $form
     * @param string[] $attributeCodes
     * @return array{tabs: \Nebula\Theme\Model\Product\FormTabs\ModuleTab[], carried: array<string, string>}|null
     */
    private function show(string $module, array $fieldsets, ModuleForm $form, array $attributeCodes): ?array
    {
        if (in_array($module, $form->failed, true)) {
            return null;
        }
        try {
            $tabs = [];
            $fieldPaths = [];
            $carried = [];
            foreach ($fieldsets as $fieldset) {
                $node = $form->nodes[$fieldset->name] ?? null;
                if (!is_array($node)) {
                    return null;
                }
                $tab = $this->tabParser->parse($fieldset, $node, $form->values, $attributeCodes);
                if (!$tab->postable) {
                    return null;
                }
                $tabs[] = $tab;
                $fieldPaths = [...$fieldPaths, ...array_column($tab->fields, 'path')];
                $carried += $tab->carried;
            }
            if ($fieldPaths === []) {
                return null;
            }
            $added = $this->withoutOwn($form->added[$module] ?? [], $attributeCodes);
            foreach ($this->postedValue->flatten($added, '') as $path => $value) {
                if (!$this->isWithin((string) $path, [...$fieldPaths, ...array_keys($carried)])) {
                    $carried[$path] = $value;
                }
            }
        } catch (UnexpectedValueException) {
            return null;
        } catch (Throwable $exception) {
            $this->logger->warning(
                'Product form tabs of ' . $module . ' could not be shown: ' . $exception->getMessage()
            );

            return null;
        }

        $posted = [];
        foreach ($carried as $path => $value) {
            $posted[$this->postedValue->name((string) $path)] = $value;
        }

        return ['tabs' => $tabs, 'carried' => $posted];
    }

    /**
     * @param \Nebula\Theme\Model\Product\FormTabs\Fieldset $fieldset
     * @return \Nebula\Theme\Model\Product\FormTabs\ModuleTab
     */
    private function named(Fieldset $fieldset): ModuleTab
    {
        return new ModuleTab($fieldset, [], [], [], false);
    }

    /**
     * @param array<string, mixed> $added
     * @param string[] $attributeCodes
     * @return array<string, mixed>
     */
    private function withoutOwn(array $added, array $attributeCodes): array
    {
        $added = array_diff_key($added, array_flip(self::OWN_FORM_DATA));
        if (is_array($added['product'] ?? null)) {
            $own = [...self::OWN_PRODUCT_DATA, ...$attributeCodes];
            $added['product'] = array_diff_key($added['product'], array_flip($own));
        }

        return $added;
    }

    /**
     * @param string $path
     * @param array<int, int|string> $parents
     * @return bool Whether the path is one of the parents, or lies under one.
     */
    private function isWithin(string $path, array $parents): bool
    {
        foreach ($parents as $parent) {
            if ($path === (string) $parent || str_starts_with($path, $parent . '.')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param \Magento\Catalog\Model\Product $product
     * @return string[]
     */
    private function visibleAttributes(Product $product): array
    {
        $codes = [];
        foreach ($product->getAttributes() as $attribute) {
            if ($attribute->getIsVisible()) {
                $codes[] = (string) $attribute->getAttributeCode();
            }
        }

        return $codes;
    }
}
