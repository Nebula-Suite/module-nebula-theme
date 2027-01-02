<?php

declare(strict_types=1);

namespace Nebula\Theme\Observer\Adminhtml;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Nebula\Theme\Model\Customer\SubmittedAddresses;

/**
 * Refuses an invalid address before core writes the customer, so a save never half succeeds.
 */
class ValidateCustomerAddresses implements ObserverInterface
{
    /**
     * @param \Nebula\Theme\Model\Customer\SubmittedAddresses $submittedAddresses
     */
    public function __construct(
        private readonly SubmittedAddresses $submittedAddresses
    ) {
    }

    /**
     * @param \Magento\Framework\Event\Observer $observer
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function execute(Observer $observer): void
    {
        $customerId = (int) $observer->getData('customer')->getId();

        $this->submittedAddresses->read($observer->getData('request'), $customerId ?: null);
    }
}
