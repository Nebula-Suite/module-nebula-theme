<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Customer;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Nebula\Theme\Api\V1\CustomerNoteManagerInterface;

/**
 * The note a customer form save asks to store.
 */
class SubmittedNote
{
    public const FIELD = 'nebula_customer_note';

    /**
     * @param \Magento\Framework\AuthorizationInterface $authorization
     * @param \Nebula\Theme\Model\Customer\NoteText $noteText
     */
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly NoteText $noteText
    ) {
    }

    /**
     * Null leaves the stored note alone: the role may not edit it, the form did not carry it, or nobody
     * touched the field. The last case keeps a customer save from undoing a note changed elsewhere while
     * the form was open.
     *
     * @param \Magento\Framework\App\RequestInterface $request
     * @return string|null
     * @throws \Magento\Framework\Exception\LocalizedException When the note is too long.
     */
    public function read(RequestInterface $request): ?string
    {
        $submitted = $request->getParam(self::FIELD);

        if (
            !is_array($submitted)
            || !is_string($submitted['text'] ?? null)
            || !$this->authorization->isAllowed(CustomerNoteManagerInterface::ACL_RESOURCE)
        ) {
            return null;
        }

        $note = $this->noteText->normalize($submitted['text']);

        return $this->noteText->fingerprint($note) === ($submitted['original'] ?? null) ? null : $note;
    }
}
