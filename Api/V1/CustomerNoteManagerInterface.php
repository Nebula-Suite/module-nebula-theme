<?php

declare(strict_types=1);

namespace Nebula\Theme\Api\V1;

/**
 * Reads and writes the internal note staff keep on a customer.
 *
 * Bound in the adminhtml area only, so the storefront, REST and GraphQL cannot construct it. The note is
 * plain text: escape it on output.
 *
 * The service does not check permissions. A caller that shows or saves a note for an administrator asks
 * `AuthorizationInterface::isAllowed(self::ACL_RESOURCE)` first.
 */
interface CustomerNoteManagerInterface
{
    public const ACL_RESOURCE = 'Nebula_Theme::customer_note';

    /** Longest note, in characters. */
    public const MAX_LENGTH = 2000;

    /**
     * @param int $customerId
     * @return string The note, or an empty string when the customer has none.
     */
    public function get(int $customerId): string;

    /**
     * Store the note, replacing the previous one. An empty note removes it.
     *
     * Surrounding whitespace is trimmed and line endings are stored as "\n".
     *
     * @param int $customerId
     * @param string $note
     * @return void
     * @throws \Magento\Framework\Exception\NoSuchEntityException When the customer does not exist.
     * @throws \Magento\Framework\Exception\LocalizedException When the note is longer than MAX_LENGTH.
     */
    public function save(int $customerId, string $note): void;
}
