<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\FormTabs;

use Magento\Framework\Module\Dir\ReverseResolver;
use Magento\Ui\DataProvider\Modifier\PoolInterface;
use ReflectionClass;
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
     * @param \Magento\Framework\Module\Dir\ReverseResolver $reverseResolver
     */
    public function __construct(
        private readonly PoolInterface $pool,
        private readonly ReverseResolver $reverseResolver
    ) {
    }

    /**
     * @inheritDoc
     */
    public function fieldsets(): array
    {
        $found = [];
        foreach ($this->pool->getModifiersInstances() as $modifier) {
            $module = $this->moduleOf($modifier);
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

    /**
     * @param object $modifier
     * @return string|null Null when the class lives in no registered module.
     */
    private function moduleOf(object $modifier): ?string
    {
        $class = new ReflectionClass($modifier);
        if (str_ends_with($class->getName(), '\\Interceptor') && $class->getParentClass() !== false) {
            $class = $class->getParentClass();
        }
        $file = $class->getFileName();

        return $file === false ? null : $this->reverseResolver->getModuleName($file);
    }
}
