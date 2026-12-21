<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\FormTabs;

use Magento\Framework\Module\Dir\Reader;
use Magento\Framework\Module\ModuleListInterface;

/**
 * Reads the top level fieldsets of every module's `view/adminhtml/ui_component/product_form.xml`.
 */
class XmlFieldsetSource implements FieldsetSourceInterface
{
    /**
     * @param \Magento\Framework\Module\ModuleListInterface $moduleList
     * @param \Magento\Framework\Module\Dir\Reader $moduleReader
     */
    public function __construct(
        private readonly ModuleListInterface $moduleList,
        private readonly Reader $moduleReader
    ) {
    }

    /**
     * @inheritDoc
     */
    public function fieldsets(): array
    {
        $found = [];
        foreach ($this->moduleList->getNames() as $module) {
            $file = $this->moduleReader->getModuleDir('view', $module) . '/adminhtml/ui_component/product_form.xml';
            if (!is_file($file)) {
                continue;
            }
            foreach ($this->topLevelFieldsets($file) as $name => $label) {
                $found[] = new Fieldset($name, $label, $module);
            }
        }

        return $found;
    }

    /**
     * @param string $file
     * @return array<string, string> Label by fieldset name.
     */
    private function topLevelFieldsets(string $file): array
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_file($file);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($xml === false) {
            return [];
        }

        $fieldsets = [];
        foreach ($xml->fieldset as $node) {
            $name = trim((string) $node['name']);
            if ($name === '') {
                continue;
            }
            $label = trim((string) ($node->settings->label ?? ''));
            $fieldsets[$name] = $label !== '' ? $label : $name;
        }

        return $fieldsets;
    }
}
