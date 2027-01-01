<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Catalog;

use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Catalog\Model\Product;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Registry;
use Nebula\Theme\Model\Product\RefusedNewProduct;

/**
 * Settles what core parked after a failed save of a new product.
 *
 * Input of a product that was saved after all is forgotten. When core refused it before storing the pictures, the
 * merchant is told to upload them again: core drops them from what it parks, so only the request still has them.
 */
class SettleRefusedProductInput
{
    public function __construct(
        private readonly RefusedNewProduct $refusedNewProduct,
        private readonly ManagerInterface $messageManager,
        private readonly Registry $registry
    ) {
    }

    /**
     * @param Save $subject
     * @param mixed $result
     * @return mixed
     */
    public function afterExecute(Save $subject, mixed $result): mixed
    {
        $saved = $this->registry->registry('current_product');
        if ($saved instanceof Product) {
            $this->refusedNewProduct->forgetIfSaved((int) $saved->getId());
        }

        $product = (array) $subject->getRequest()->getPostValue('product', []);
        $images = $product['media_gallery']['images'] ?? null;

        if (is_array($images) && $this->refusedNewProduct->losesPictures($images)) {
            $this->messageManager->addNoticeMessage(
                (string) __('Some pictures were not kept. Upload them again before you save.')
            );
        }

        return $result;
    }
}
