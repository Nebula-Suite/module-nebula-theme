<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard\Service;

use Magento\Framework\DataObject;
use Nebula\Theme\Api\V1\DashboardScopeInterface;

/**
 * The scope of one widget block: its layout arguments `period_days` and `store_ids`, and the
 * page's scope for the one that is not set.
 */
class WidgetScope
{
    public function __construct(
        private readonly DashboardScopeInterface $pageScope,
        private readonly StoreScope $storeScope,
    ) {
    }

    /**
     * @param DataObject $block
     * @return DashboardScopeInterface
     * @throws \Magento\Framework\Exception\NoSuchEntityException When `store_ids` names an unknown store view.
     */
    public function forBlock(DataObject $block): DashboardScopeInterface
    {
        return new FixedScope(
            max(1, (int) ($block->getData('period_days') ?? $this->pageScope->getPeriodDays())),
            $block->hasData('store_ids')
                ? $this->storeScope->storeIds($block->getData('store_ids'))
                : $this->pageScope->getStoreIds()
        );
    }
}
