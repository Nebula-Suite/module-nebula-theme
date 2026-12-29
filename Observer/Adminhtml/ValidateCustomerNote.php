<?php

declare(strict_types=1);

namespace Nebula\Theme\Observer\Adminhtml;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Nebula\Theme\Model\Customer\SubmittedNote;

/**
 * Refuses a note that is too long before core writes the customer, so a save never half succeeds.
 */
class ValidateCustomerNote implements ObserverInterface
{
    /**
     * @param \Nebula\Theme\Model\Customer\SubmittedNote $submittedNote
     */
    public function __construct(
        private readonly SubmittedNote $submittedNote
    ) {
    }

    /**
     * @param \Magento\Framework\Event\Observer $observer
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function execute(Observer $observer): void
    {
        $this->submittedNote->read($observer->getData('request'));
    }
}
