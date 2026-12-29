<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Customer;

use Magento\Customer\Model\CustomerRegistry;
use Magento\Framework\App\ResourceConnection;
use Nebula\Theme\Api\V1\CustomerNoteManagerInterface;

/**
 * Keeps the note in its own table rather than a customer attribute: attributes travel with the customer
 * into REST, GraphQL, email variables and exports, and the note must stay in the admin.
 */
class NoteManager implements CustomerNoteManagerInterface
{
    private const TABLE = 'nebula_customer_note';

    /**
     * @param \Magento\Framework\App\ResourceConnection $resource
     * @param \Magento\Customer\Model\CustomerRegistry $customerRegistry
     * @param \Nebula\Theme\Model\Customer\NoteText $noteText
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly CustomerRegistry $customerRegistry,
        private readonly NoteText $noteText
    ) {
    }

    /**
     * @inheritDoc
     */
    public function get(int $customerId): string
    {
        $connection = $this->resource->getConnection();

        return (string) $connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName(self::TABLE), ['note'])
                ->where('customer_id = ?', $customerId)
        );
    }

    /**
     * @inheritDoc
     */
    public function save(int $customerId, string $note): void
    {
        $note = $this->noteText->normalize($note);
        $this->customerRegistry->retrieve((string) $customerId);

        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);

        if ($note === '') {
            $connection->delete($table, ['customer_id = ?' => $customerId]);

            return;
        }

        $connection->insertOnDuplicate($table, ['customer_id' => $customerId, 'note' => $note], ['note']);
    }
}
