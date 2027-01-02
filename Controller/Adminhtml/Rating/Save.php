<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\Rating;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Review\Model\Rating\OptionFactory;
use Nebula\Form\Model\Form\SavePipeline;

class Save extends AbstractRating implements HttpPostActionInterface
{
    public function __construct(
        \Magento\Backend\App\Action\Context $context,
        \Magento\Framework\Registry $coreRegistry,
        \Magento\Framework\View\Result\PageFactory $resultPageFactory,
        \Magento\Framework\View\LayoutFactory $layoutFactory,
        \Magento\Framework\Controller\Result\JsonFactory $resultJsonFactory,
        \Magento\Backend\Model\Session $backendSession,
        \Magento\Review\Model\RatingFactory $ratingFactory,
        private readonly OptionFactory $optionFactory,
        private readonly SavePipeline $savePipeline
    ) {
        parent::__construct(
            $context,
            $coreRegistry,
            $resultPageFactory,
            $layoutFactory,
            $resultJsonFactory,
            $backendSession,
            $ratingFactory
        );
    }

    public function execute(): \Magento\Framework\Controller\ResultInterface
    {
        $this->initEntityId();
        $resultRedirect = $this->resultRedirectFactory->create();
        $post = $this->getRequest()->getPostValue();
        $ratingId = (int) $this->getRequest()->getParam('id');

        if (!$post) {
            if ($this->isAjaxRequest()) {
                return $this->resultJsonFactory->create()->setData([
                    'success' => false,
                    'message' => (string) __('No rating data was submitted.'),
                ]);
            }

            return $resultRedirect->setPath('review/rating/index');
        }

        try {
            // The save events fire around this entity's own persistence: `nebula_form_save_before`
            // may rewrite the payload, `_after` sees the saved id. See SavePipeline::around().
            $saved = $this->savePipeline->around(
                'review_rating_edit',
                $post,
                ['entityId' => $ratingId ?: null],
                fn (array $data): array => ['entityId' => $this->persist($data, $ratingId)]
            );

            $this->messageManager->addSuccessMessage(__('You saved the rating.'));
            $this->backendSession->setRatingData(false);

            if ($this->isAjaxRequest()) {
                return $this->resultJsonFactory->create()->setData([
                    'success' => true,
                    'message' => (string) __('You saved the rating.'),
                    'redirectUrl' => $this->getUrl('review/rating/index'),
                    'entityId' => (int) $saved['entityId'],
                ]);
            }

            return $resultRedirect->setPath('review/rating/index');
        } catch (\Exception $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
            $this->backendSession->setRatingData($post);

            if ($ratingId > 0) {
                $this->initRating(true);
            }

            if ($this->isAjaxRequest()) {
                $payload = $this->createFormPayload($ratingId > 0);
                $payload['success'] = false;
                $payload['message'] = $exception->getMessage();

                return $this->resultJsonFactory->create()->setData($payload);
            }

            return $resultRedirect->setPath(
                $ratingId > 0 ? 'nebula/rating/edit' : 'nebula/rating/new',
                $ratingId > 0 ? ['id' => $ratingId] : []
            );
        }
    }

    /**
     * Persist the rating and its options, exactly as this controller always has.
     *
     * Reads the request rather than $data for the fields it always read, because a rating's stores,
     * option titles and entity id are not flat form values; $data is passed so a before-observer's
     * rewrite of the flat fields still lands.
     *
     * @param array<string, mixed> $data
     */
    private function persist(array $data, int $ratingId): int
    {
        $rating = $this->ratingFactory->create();
        // Store ids are posted as strings; core inserts each one as is, so a second 0 breaks the unique key.
        $stores = array_values(array_unique([
            0,
            ...array_map('intval', (array) $this->getRequest()->getParam('stores', [])),
        ]));

        $position = (int) $this->getRequest()->getParam('position');
        $isActive = (bool) $this->getRequest()->getParam('is_active');

        $rating->setRatingCode((string) ($data['rating_code'] ?? $this->getRequest()->getParam('rating_code')))
            ->setRatingCodes($this->getRequest()->getParam('rating_codes'))
            ->setStores($stores)
            ->setPosition($position)
            ->setId($ratingId ?: null)
            ->setIsActive($isActive)
            ->setEntityId($this->coreRegistry->registry('entityId'))
            ->save();

        $options = $this->getRequest()->getParam('option_title');
        if (is_array($options)) {
            $i = 1;
            foreach ($options as $key => $optionCode) {
                $optionModel = $this->optionFactory->create();
                if (!preg_match('/^add_([0-9]*?)$/', (string) $key)) {
                    $optionModel->setId($key);
                }

                $optionModel->setCode($optionCode)
                    ->setValue($i)
                    ->setRatingId($rating->getId())
                    ->setPosition($i)
                    ->save();
                $i++;
            }
        }

        return (int) $rating->getId();
}
}
