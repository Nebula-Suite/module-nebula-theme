<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Theme\Api\V1\CustomerNoteManagerInterface;
use Nebula\Theme\Model\Customer\NoteText;
use Nebula\Theme\Model\Customer\SubmittedNote;

/**
 * The internal note field on the customer form.
 */
class CustomerNote implements ArgumentInterface
{
    /**
     * @param \Magento\Framework\AuthorizationInterface $authorization
     * @param \Nebula\Theme\Api\V1\CustomerNoteManagerInterface $noteManager
     * @param \Nebula\Theme\Model\Customer\NoteText $noteText
     */
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly CustomerNoteManagerInterface $noteManager,
        private readonly NoteText $noteText
    ) {
    }

    /**
     * @return bool
     */
    public function isAllowed(): bool
    {
        return $this->authorization->isAllowed(CustomerNoteManagerInterface::ACL_RESOURCE);
    }

    /**
     * @param int $customerId Zero for a customer that is being created.
     * @return string
     */
    public function getNote(int $customerId): string
    {
        return $customerId > 0 ? $this->noteManager->get($customerId) : '';
    }

    /**
     * @param string $note
     * @return string
     */
    public function getFingerprint(string $note): string
    {
        return $this->noteText->fingerprint($note);
    }

    /**
     * @return string
     */
    public function getFieldName(): string
    {
        return SubmittedNote::FIELD;
    }

    /**
     * @return int
     */
    public function getMaxLength(): int
    {
        return CustomerNoteManagerInterface::MAX_LENGTH;
    }
}
