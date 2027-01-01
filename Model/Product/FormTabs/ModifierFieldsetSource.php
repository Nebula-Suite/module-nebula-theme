<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\FormTabs;

use Magento\Ui\DataProvider\Modifier\PoolInterface;
use Throwable;

/**
 * Asks each modifier of the product form pool what it adds to an empty form.
 *
 * A modifier that needs form data it does not get here, or throws for any other reason, adds
 * nothing to the list: the notice is advice and must never stop the product form from opening.
 */
class ModifierFieldsetSource implements FieldsetSourceInterface
{
    private const FIELDSET = 'fieldset';

    /**
     * @param \Magento\Ui\DataProvider\Modifier\PoolInterface $pool
     * @param \Nebula\Theme\Model\Product\FormTabs\ModuleOf $moduleOf
     */
    public function __construct(
        private readonly PoolInterface $pool,
        private readonly ModuleOf $moduleOf
    ) {
    }

    /**
     * @inheritDoc
     */
    public function fieldsets(): array
    {
        $found = [];
        foreach ($this->pool->getModifiersInstances() as $modifier) {
            $module = $this->moduleOf->modifier($modifier);
            if ($module === null) {
                continue;
            }
            try {
                $meta = $modifier->modifyMeta([]);
            } catch (Throwable) {
                continue;
            }
            foreach ($meta as $name => $node) {
                $config = $node['arguments']['data']['config'] ?? [];
                if (($config['componentType'] ?? null) !== self::FIELDSET) {
                    continue;
                }
                $label = trim((string) ($config['label'] ?? ''));
                $found[] = new Fieldset((string) $name, $label !== '' ? $label : (string) $name, $module);
            }
        }

        return $found;
    }
}
