<?php

declare(strict_types=1);

namespace Nebula\Theme\Block\Adminhtml\Product;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Nebula\Theme\Model\Product\FormTabs\ModuleTab;
use Nebula\Theme\Model\Product\FormTabs\ModuleTabs;
use Throwable;

/**
 * Tells the merchant which product form tabs, or fields in them, of other modules the Nebula product form does not show.
 */
class UnrenderedTabsNotice extends Template
{
    /**
     * @param \Magento\Framework\View\Element\Template\Context $context
     * @param \Nebula\Theme\Model\Product\FormTabs\ModuleTabs $moduleTabs
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly ModuleTabs $moduleTabs,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return string[] One entry per tab. Empty when all are shown, or when they cannot be found.
     */
    public function getMissing(): array
    {
        try {
            $missing = [];
            foreach ($this->moduleTabs->tabs() as $tab) {
                if ($tab->fields === [] || $tab->omitted !== []) {
                    $missing[] = $this->describe($tab);
                }
            }

            return $missing;
        } catch (Throwable $exception) {
            $this->_logger->warning('Unrendered product form tabs could not be listed: ' . $exception->getMessage());

            return [];
        }
    }

    /**
     * @param \Nebula\Theme\Model\Product\FormTabs\ModuleTab $tab
     * @return string
     */
    private function describe(ModuleTab $tab): string
    {
        $fieldset = $tab->fieldset;

        return $tab->fields === []
            ? (string) __('%1 (%2)', $fieldset->label, $fieldset->module)
            : (string) __('%1: %2 (%3)', $fieldset->label, implode(', ', $tab->omitted), $fieldset->module);
    }
}
