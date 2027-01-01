<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\FormTabs;

use Magento\Catalog\Model\Product;
use Magento\Ui\Config\DataFactory;
use Magento\Ui\DataProvider\Modifier\PoolInterface;
use Throwable;

/**
 * Builds the part of core's product form that other modules own: their fieldsets and the data they load.
 */
class FormReader
{
    private const FORM = 'product_form';

    /**
     * @param \Magento\Ui\DataProvider\Modifier\PoolInterface $pool
     * @param \Magento\Ui\Config\DataFactory $configFactory
     * @param \Nebula\Theme\Model\Product\FormTabs\UnrenderedFieldsets $unrenderedFieldsets
     * @param \Nebula\Theme\Model\Product\FormTabs\ModuleOf $moduleOf
     */
    public function __construct(
        private readonly PoolInterface $pool,
        private readonly DataFactory $configFactory,
        private readonly UnrenderedFieldsets $unrenderedFieldsets,
        private readonly ModuleOf $moduleOf
    ) {
    }

    /**
     * Runs only the modifiers of other modules, in core's order. One that throws is left out, with its module.
     *
     * @param \Magento\Catalog\Model\Product $product
     * @param string[] $attributeCodes Attributes core's form loads into the data the modifiers get.
     * @return \Nebula\Theme\Model\Product\FormTabs\ModuleForm
     */
    public function read(Product $product, array $attributeCodes): ModuleForm
    {
        $id = (string) $product->getId();
        $data = [$id => ['product' => array_intersect_key($product->getData(), array_flip($attributeCodes))]];
        $meta = [];
        $added = [];
        $failed = [];
        foreach ($this->pool->getModifiersInstances() as $modifier) {
            $module = $this->moduleOf->modifier($modifier);
            if ($module === null || $this->unrenderedFieldsets->isOwn($module)) {
                continue;
            }
            try {
                $nextMeta = (array) $modifier->modifyMeta($meta);
                $nextData = (array) $modifier->modifyData($data);
            } catch (Throwable) {
                $failed[$module] = true;
                continue;
            }
            $added[$module] = array_replace_recursive(
                $added[$module] ?? [],
                $this->added((array) ($nextData[$id] ?? []), $data[$id])
            );
            $meta = $nextMeta;
            $data = [$id => (array) ($nextData[$id] ?? [])] + $nextData;
        }

        $config = $this->configFactory->create(['componentName' => self::FORM])->get(self::FORM);

        return new ModuleForm(
            array_replace_recursive((array) ($config['children'] ?? []), $meta),
            $data[$id],
            array_map(fn (array $ofModule): array => $this->current($ofModule, $data[$id]), $added),
            array_keys($failed)
        );
    }

    /**
     * @param array<int|string, mixed> $after
     * @param array<int|string, mixed> $before
     * @return array<int|string, mixed> What `$after` holds under keys that `$before` lacks.
     */
    private function added(array $after, array $before): array
    {
        $added = [];
        foreach ($after as $key => $value) {
            if (!array_key_exists($key, $before)) {
                $added[$key] = $value;
            } elseif (is_array($value) && is_array($before[$key])) {
                $inner = $this->added($value, $before[$key]);
                if ($inner !== []) {
                    $added[$key] = $inner;
                }
            }
        }

        return $added;
    }

    /**
     * A later modifier can change or remove what an earlier one added, and core's form posts the end result.
     *
     * @param array<int|string, mixed> $added
     * @param array<int|string, mixed> $final
     * @return array<int|string, mixed> The keys of `$added` that `$final` still has, with its values.
     */
    private function current(array $added, array $final): array
    {
        $current = [];
        foreach (array_intersect_key($added, $final) as $key => $value) {
            $current[$key] = is_array($value) && is_array($final[$key])
                ? $this->current($value, $final[$key])
                : $final[$key];
        }

        return $current;
    }
}
