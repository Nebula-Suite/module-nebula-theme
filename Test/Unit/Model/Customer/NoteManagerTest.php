<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Customer;

use Magento\Customer\Model\CustomerRegistry;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Theme\Api\V1\CustomerNoteManagerInterface;
use Nebula\Theme\Model\Customer\NoteManager;
use Nebula\Theme\Model\Customer\NoteText;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class NoteManagerTest extends TestCase
{
    private AdapterInterface&MockObject $connection;

    private CustomerRegistry&MockObject $customerRegistry;

    protected function setUp(): void
    {
        $this->connection = $this->createMock(AdapterInterface::class);
        $this->customerRegistry = $this->createMock(CustomerRegistry::class);
    }

    public function testANoteIsStoredNormalized(): void
    {
        $this->connection->expects(self::once())->method('insertOnDuplicate')
            ->with('nebula_customer_note', ['customer_id' => 7, 'note' => "a\nb"], ['note']);
        $this->connection->expects(self::never())->method('delete');

        $this->manager()->save(7, " a\r\nb ");
    }

    public function testAnEmptyNoteRemovesTheRow(): void
    {
        $this->connection->expects(self::once())->method('delete')
            ->with('nebula_customer_note', ['customer_id = ?' => 7]);
        $this->connection->expects(self::never())->method('insertOnDuplicate');

        $this->manager()->save(7, "  \r\n ");
    }

    public function testAnUnknownCustomerIsRefusedBeforeAnyWrite(): void
    {
        $this->customerRegistry->method('retrieve')->willThrowException(new NoSuchEntityException());
        $this->connection->expects(self::never())->method('insertOnDuplicate');

        $this->expectException(NoSuchEntityException::class);
        $this->manager()->save(7, 'note');
    }

    public function testATooLongNoteIsRefusedBeforeAnyWrite(): void
    {
        $this->connection->expects(self::never())->method('insertOnDuplicate');

        $this->expectException(LocalizedException::class);
        $this->manager()->save(7, str_repeat('a', CustomerNoteManagerInterface::MAX_LENGTH + 1));
    }

    private function manager(): NoteManager
    {
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($this->connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return new NoteManager($resource, $this->customerRegistry, new NoteText());
    }
}
