<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\Product\Set;

use Magento\Catalog\Controller\Adminhtml\Product\Set\Add as CoreAdd;
use Nebula\Form\Block\Form;

/**
 * New Attribute Set, rendered as a Nebula form.
 *
 * A controller preference rather than a layout override, because core's Add
 * builds its block with `createBlock()` and hands it straight to `addContent()`
 * after the page exists. That block has no layout name, so there is nothing for
 * a `<referenceBlock remove>` or for SuppressLegacyForm to catch, and the
 * definition's `route` key cannot claim a block that was never in the layout.
 *
 * This page stays its own route rather than becoming a panel on the listing,
 * which is where the other create forms went. Saving an attribute set redirects
 * to the full edit page with the drag-and-drop group tree, so a panel would open
 * over the grid and immediately navigate away from it, which is worse than the
 * page it replaced rather than better.
 */
class Add extends CoreAdd
{
    /**
     * @return \Magento\Backend\Model\View\Result\Page
     */
    public function execute()
    {
        // Registers the product entity type, which the save controller reads
        // back when it builds the set from its skeleton.
        $this->_setTypeId();

        /** @var \Magento\Backend\Model\View\Result\Page $resultPage */
        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Magento_Catalog::catalog_attributes_sets');
        $resultPage->getConfig()->getTitle()->prepend(__('New Attribute Set'));

        $block = $resultPage->getLayout()->createBlock(Form::class, 'nebula.attribute_set_add_form');
        if ($block !== false) {
            $block->setData('form_id', 'catalog_product_set_add');
            $resultPage->addContent($block);
            // The form header is this page's title. Removed here, not in layout XML, so that
            // core's own action under the legacy theme keeps its heading.
            $resultPage->getLayout()->unsetElement('page.title');
        }

        return $resultPage;
    }
}
