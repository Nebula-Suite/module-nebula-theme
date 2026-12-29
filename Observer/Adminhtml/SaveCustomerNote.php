<?php

declare(strict_types=1);

namespace Nebula\Theme\Observer\Adminhtml;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Nebula\Theme\Api\V1\CustomerNoteManagerInterface;
use Nebula\Theme\Model\Customer\SubmittedNote;

/**
 * Stores the internal note posted with the customer form. Runs after the save, when a new customer has an id.
 */
class SaveCustomerNote implements ObserverInterface
{
    /**
     * @param \Nebula\Theme\Model\Customer\SubmittedNote $submittedNote
     * @param \Nebula\Theme\Api\V1\CustomerNoteManagerInterface $noteManager
     */
    public function __construct(
        private readonly SubmittedNote $submittedNote,
        private readonly CustomerNoteManagerInterface $noteManager
    ) {
    }

    /**
     * @param \Magento\Framework\Event\Observer $observer
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function execute(Observer $observer): void
    {
        $note = $this->submittedNote->read($observer->getData('request'));

        if ($note !== null) {
            $this->noteManager->save((int) $observer->getData('customer')->getId(), $note);
        }
    }
}
