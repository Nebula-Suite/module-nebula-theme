<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel\Review;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Review\Model\Review;
use Magento\Review\Model\ResourceModel\Rating\CollectionFactory as RatingCollectionFactory;
use Nebula\Component\Model\BaseCurrencySymbol;
use Nebula\Theme\Model\Source\StoreView;

/**
 * Backing data for the "New Review" modal on the Reviews grid (Alpine
 * nebulaReviewModal). The modal posts straight to the stock create controller
 * `review/product/post`, which builds the review, its rating votes and the
 * aggregate. This view model only supplies the field options and endpoint URLs;
 * it owns no persistence.
 */
class NewReview implements ArgumentInterface
{
    /** Request parameter that shows the grid with the modal already open. */
    public const OPEN_PARAM = 'new_review';

    public function __construct(
        private readonly UrlInterface $urlBuilder,
        private readonly FormKey $formKey,
        private readonly StoreView $storeViewSource,
        private readonly RatingCollectionFactory $ratingCollectionFactory,
        private readonly BaseCurrencySymbol $currencySymbol,
        private readonly RequestInterface $request,
    ) {
    }

    public function isOpenRequested(): bool
    {
        return (bool) $this->request->getParam(self::OPEN_PARAM);
    }

    /**
     * The stock create-review controller. Full-page POST, redirects back to the
     * grid (or to pending) with a success message.
     */
    public function getPostUrl(): string
    {
        return $this->urlBuilder->getUrl('review/product/post');
    }

    /** Generic, paginated selection endpoint used by the product picker. */
    public function getSearchUrl(): string
    {
        return $this->urlBuilder->getUrl('nebula/selection/search');
    }

    /**
     * @return string the symbol the product picker prints before a price
     */
    public function getCurrencySymbol(): string
    {
        return $this->currencySymbol->get();
    }

    public function getFormKey(): string
    {
        return $this->formKey->getFormKey();
    }

    /**
     * Status options for the review. Pending is the sensible default for an
     * admin-authored review, matching the stock form.
     *
     * @return list<array{value: int, label: string, selected: bool}>
     */
    public function getStatusOptions(): array
    {
        return [
            ['value' => Review::STATUS_PENDING, 'label' => (string) __('Pending'), 'selected' => true],
            ['value' => Review::STATUS_APPROVED, 'label' => (string) __('Approved'), 'selected' => false],
            ['value' => Review::STATUS_NOT_APPROVED, 'label' => (string) __('Not Approved'), 'selected' => false],
        ];
    }

    /**
     * Selectable store views for the review's visibility. The tree source is
     * flattened to its concrete store-view leaves; headers (no value) and the
     * "All Store Views" sentinel (value 0) are dropped, so the multiselect
     * offers only real store views. The template preselects them all, which
     * makes an admin-authored review visible everywhere by default. Depth is
     * kept so the template can indent nested store views.
     *
     * @return list<array{value: string, label: string, depth: int}>
     */
    public function getStoreOptions(): array
    {
        $options = [];
        foreach ($this->storeViewSource->toOptionArray() as $row) {
            $value = $row['value'] ?? null;
            if ($value === null || $value === '' || $value === '0') {
                continue;
            }
            $options[] = [
                'value' => (string) $value,
                'label' => (string) ($row['label'] ?? ''),
                'depth' => (int) ($row['depth'] ?? 0),
            ];
        }

        return $options;
    }

    /**
     * Product rating dimensions (Quality, Value, Price, ...) with a
     * star-value → option-id map. The stock controller expects
     * `ratings[<ratingId>] = <optionId>`, so the template posts the option id
     * for the chosen star. Ratings are optional: a dimension left unrated posts
     * nothing. Dimensions with no options are skipped.
     *
     * @return list<array{id: int, code: string, valueToOption: array<int, int>}>
     */
    public function getRatings(): array
    {
        $collection = $this->ratingCollectionFactory->create()
            ->addEntityFilter('product')
            ->setPositionOrder()
            ->load()
            ->addOptionToItems();

        $ratings = [];
        foreach ($collection as $rating) {
            $valueToOption = [];
            foreach ((array) $rating->getOptions() as $option) {
                $valueToOption[(int) $option->getValue()] = (int) $option->getId();
            }
            if ($valueToOption === []) {
                continue;
            }
            ksort($valueToOption);
            $ratings[] = [
                'id' => (int) $rating->getId(),
                'code' => (string) $rating->getRatingCode(),
                'valueToOption' => $valueToOption,
            ];
        }

        return $ratings;
    }
}
