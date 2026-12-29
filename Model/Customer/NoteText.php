<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Customer;

use Magento\Framework\Exception\LocalizedException;
use Nebula\Theme\Api\V1\CustomerNoteManagerInterface;

/**
 * The stored form of an internal customer note.
 */
class NoteText
{
    /**
     * @param string $note
     * @return string
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function normalize(string $note): string
    {
        // Browsers submit a textarea with CRLF line endings.
        $note = trim(str_replace(["\r\n", "\r"], "\n", $note));

        if (mb_strlen($note) > CustomerNoteManagerInterface::MAX_LENGTH) {
            throw new LocalizedException(
                __('The internal note can have at most %1 characters.', CustomerNoteManagerInterface::MAX_LENGTH)
            );
        }

        return $note;
    }

    /**
     * Identifies the text a form was opened with, so an untouched field can be told from an edit.
     *
     * @param string $normalizedNote
     * @return string
     */
    public function fingerprint(string $normalizedNote): string
    {
        return hash('sha256', $normalizedNote);
    }
}
