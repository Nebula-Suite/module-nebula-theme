<?php

declare(strict_types=1);

namespace Nebula\Theme\Block\Adminhtml\Product;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Nebula\Theme\Model\Product\FormTabs\Fieldset;
use Nebula\Theme\Model\Product\FormTabs\UnrenderedFieldsets;
use Throwable;

/**
 * Tells the merchant which product form tabs of other modules the Nebula product form does not show.
 */
class UnrenderedTabsNotice extends Template
{
    /**
     * @param \Magento\Framework\View\Element\Template\Context $context
     * @param \Nebula\Theme\Model\Product\FormTabs\UnrenderedFieldsets $unrenderedFieldsets
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly UnrenderedFieldsets $unrenderedFieldsets,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return \Nebula\Theme\Model\Product\FormTabs\Fieldset[] Empty when none, or when they cannot be found.
     */
    public function getFieldsets(): array
    {
        try {
            return $this->unrenderedFieldsets->list();
        } catch (Throwable $exception) {
            $this->_logger->warning('Unrendered product form tabs could not be listed: ' . $exception->getMessage());

            return [];
        }
    }

    /**
     * @param \Nebula\Theme\Model\Product\FormTabs\Fieldset $fieldset
     * @return string
     */
    public function describe(Fieldset $fieldset): string
    {
        return (string) __('%1 (%2)', $fieldset->label, $fieldset->module);
    }
}
