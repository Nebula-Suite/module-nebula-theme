<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Framework\DataObject;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Api\WebsiteRepositoryInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Theme\Model\Product\RefusedNewProduct;

/**
 * ViewModel for the `website_checkboxes` snippet. Exposes the configured
 * websites list without forcing the phtml to reach for ObjectManager.
 */
class WebsiteCheckboxes implements ArgumentInterface
{
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly WebsiteRepositoryInterface $websiteRepository
    ) {
    }

    /**
     * The websites ticked on open. A saved product shows its own. A new one also gets the default website,
     * or the only website when there is one and nothing else is ticked, as core's `Websites` modifier does
     * (`getFieldsForFieldset()`, `setDefaultWebsiteIdIfNoneAreSelected()`). One back from a refused save shows what
     * was ticked.
     *
     * @return list<int>
     */
    public function getCheckedWebsiteIds(?DataObject $entity): array
    {
        $stored = $entity !== null && method_exists($entity, 'getWebsiteIds') ? $entity->getWebsiteIds() : [];
        $checked = array_map('intval', (array) $stored);
        if ($entity !== null && ($entity->getId() || $entity->getData(RefusedNewProduct::FLAG))) {
            return array_values(array_unique($checked));
        }

        $websiteIds = array_map(static fn (WebsiteInterface $website): int => (int) $website->getId(), $this->getWebsites());
        $defaultId = (int) $this->websiteRepository->getDefault()->getId();
        if (in_array($defaultId, $websiteIds, true)) {
            $checked[] = $defaultId;
        }
        if ($checked === [] && count($websiteIds) === 1) {
            $checked[] = $websiteIds[0];
        }

        return array_values(array_unique($checked));
    }

    /**
     * @return list<WebsiteInterface>
     */
    public function getWebsites(): array
    {
        return array_values($this->storeManager->getWebsites());
    }
}
