<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\Product;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;

/**
 * Deletes the product the edit form is open on. Core only deletes products through the grid's
 * mass action, so the edit form's Delete button has no route of its own to post to.
 */
class Delete extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Catalog::products';

    /**
     * @param Context $context
     * @param ProductRepositoryInterface $productRepository
     * @param LoggerInterface $logger
     */
    public function __construct(
        Context $context,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create();
        $id = (int) $this->getRequest()->getParam('id');

        if ($id <= 0) {
            $this->messageManager->addErrorMessage(
                __('We can\'t delete this product because of an incorrect product ID.')
            );

            return $redirect->setPath('catalog/product/index');
        }

        try {
            $this->productRepository->delete($this->productRepository->getById($id, true));
            $this->messageManager->addSuccessMessage(__('You deleted the product.'));

            return $redirect->setPath('catalog/product/index');
        } catch (NoSuchEntityException) {
            $this->messageManager->addErrorMessage(__('This product no longer exists.'));

            return $redirect->setPath('catalog/product/index');
        } catch (\Throwable $exception) {
            $this->logger->error($exception->getMessage(), ['exception' => $exception]);
            $this->messageManager->addErrorMessage(__('We couldn\'t delete this product. Please see the server log for details.'));

            return $redirect->setPath('catalog/product/edit', ['id' => $id]);
        }
    }
}
