<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\FormTabs;

/**
 * The fieldsets other modules add to core's product form.
 *
 * Nebula replaces `product_form`, so every fieldset a third party module adds to it, in XML or from
 * a modifier, has no place on the page until {@see ModuleTabs} gives it one. Magento and Nebula
 * modules are left out: their fieldsets are covered by the Nebula form's own sections.
 */
class UnrenderedFieldsets
{
    /**
     * @param \Nebula\Theme\Model\Product\FormTabs\FieldsetSourceInterface[] $sources
     * @param string[] $ownModulePrefixes Prefixes of modules whose fieldsets Nebula covers itself.
     */
    public function __construct(
        private readonly array $sources = [],
        private readonly array $ownModulePrefixes = ['Magento_', 'Nebula_', 'MageOS_']
    ) {
    }

    /**
     * @return \Nebula\Theme\Model\Product\FormTabs\Fieldset[] Once per module and name, in module order.
     */
    public function list(): array
    {
        $unique = [];
        foreach ($this->sources as $source) {
            foreach ($source->fieldsets() as $fieldset) {
                if (!$this->isOwn($fieldset->module)) {
                    $unique[$fieldset->module . '/' . $fieldset->name] ??= $fieldset;
                }
            }
        }
        $fieldsets = array_values($unique);
        usort(
            $fieldsets,
            static fn (Fieldset $a, Fieldset $b): int => [$a->module, $a->label] <=> [$b->module, $b->label]
        );

        return $fieldsets;
    }

    /**
     * @param string $module
     * @return bool Whether Nebula covers the module's fieldsets itself.
     */
    public function isOwn(string $module): bool
    {
        foreach ($this->ownModulePrefixes as $prefix) {
            if (str_starts_with($module, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
