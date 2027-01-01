<?php

declare(strict_types=1);

namespace Nebula\Theme\Observer;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Nebula\Component\Model\Event\DefinitionResolveEvent;

/**
 * Magento opens Pending Reviews to either review right, and a definition holds one `acl`.
 */
class PendingReviewGridAccess implements ObserverInterface
{
    private const GRID_ID = 'review_product_pending';

    public function __construct(
        private readonly AuthorizationInterface $authorization
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $event = $observer->getData('event');
        if (
            !$event instanceof DefinitionResolveEvent
            || $event->getType() !== 'grid'
            || $event->getId() !== self::GRID_ID
        ) {
            return;
        }

        $definition = $event->getDefinition();
        if (
            ($definition['acl'] ?? '') !== 'Magento_Review::pending'
            || $this->authorization->isAllowed('Magento_Review::pending')
            || !$this->authorization->isAllowed('Magento_Review::reviews_all')
        ) {
            return;
        }

        $definition['acl'] = 'Magento_Review::reviews_all';
        $event->setDefinition($definition);
    }
}
