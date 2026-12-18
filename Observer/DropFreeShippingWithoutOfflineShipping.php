<?php

declare(strict_types=1);

namespace Nebula\Theme\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Nebula\Component\Model\Event\DefinitionResolveEvent;

/**
 * The cart rule form's Free Shipping field belongs to Magento_OfflineShipping, so the
 * field is removed when that module is disabled.
 */
class DropFreeShippingWithoutOfflineShipping implements ObserverInterface
{
    private const FORM_ID = 'sales_rule_edit';

    public function __construct(
        private readonly ModuleManager $moduleManager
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
            || $event->getType() !== 'form'
            || $event->getId() !== self::FORM_ID
            || $this->moduleManager->isEnabled('Magento_OfflineShipping')
        ) {
            return;
        }

        $definition = $event->getDefinition();
        unset($definition['fieldsets']['actions']['fields']['simple_free_shipping']);
        $event->setDefinition($definition);
    }
}
