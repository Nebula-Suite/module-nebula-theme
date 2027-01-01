<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\MenuBadge;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Review\Model\Review;
use Magento\Review\Model\ResourceModel\Review\CollectionFactory;
use Nebula\Core\Api\V1\MenuBadgeProviderInterface;

/**
 * Live badge for the "Pending Reviews" menu item: the number of reviews still
 * awaiting moderation. Consumed by the Nebula sidebar via the generic
 * MenuBadgeProviderInterface (bound into the Menu block's badgeProviders).
 */
class PendingReviewsBadge implements MenuBadgeProviderInterface
{
    private const MENU_ITEM_ID = 'Nebula_Menu::marketing_reviews_pending';

    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly ModuleManager $moduleManager,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    /**
     * @return array<string, int>
     */
    public function getBadges(): array
    {
        // Magento_Review may be disabled; the review table is then not a thing to query, and a
        // badge for a queue nobody can open is noise. Checked here, at the call, so the provider
        // can be constructed (it is bound as a lazy proxy) without touching Review at all.
        //
        // RETAINED REFERENCE IMPLEMENTATION, NOT LIVE DEFENSIVE CODE. Measured 2026-09-18:
        // on any install that has an admin at all this condition cannot be
        // false, so the branch below is unreachable today. It stays because it is the codebase's
        // only worked example of guard-and-degrade, and six other call sites should copy this
        // shape rather than invent one. Do not delete it as dead, and do not trust it as active.
        if (!$this->moduleManager->isEnabled('Magento_Review')) {
            return [];
        }

        if (
            !$this->authorization->isAllowed('Magento_Review::reviews_all')
            && !$this->authorization->isAllowed('Magento_Review::pending')
        ) {
            return [];
        }

        $count = (int) $this->collectionFactory->create()
            ->addStatusFilter(Review::STATUS_PENDING)
            ->getSize();

        return $count > 0 ? [self::MENU_ITEM_ID => $count] : [];
    }
}
