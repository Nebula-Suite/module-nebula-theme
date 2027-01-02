<?php

declare(strict_types=1);

namespace Nebula\Theme\Observer\Adminhtml;

use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Nebula\Theme\Model\Customer\SubmittedAddresses;

/**
 * Stores the address changes posted with the customer form. Core's customer save leaves addresses alone, and
 * only after it does a new customer have an id.
 */
class SaveCustomerAddresses implements ObserverInterface
{
    /**
     * @param \Nebula\Theme\Model\Customer\SubmittedAddresses $submittedAddresses
     * @param \Magento\Customer\Api\AddressRepositoryInterface $addressRepository
     */
    public function __construct(
        private readonly SubmittedAddresses $submittedAddresses,
        private readonly AddressRepositoryInterface $addressRepository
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
        $changes = $this->submittedAddresses->read($observer->getData('request'), $customerId);

        foreach ($changes['remove'] as $addressId) {
            $this->addressRepository->deleteById($addressId);
        }

        foreach ($changes['save'] as $address) {
            $address->setCustomerId($customerId);
            $this->addressRepository->save($address);
        }
    }
}
