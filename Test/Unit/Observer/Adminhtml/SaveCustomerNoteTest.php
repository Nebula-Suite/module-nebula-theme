<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Observer\Adminhtml;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Event\Observer;
use Nebula\Theme\Api\V1\CustomerNoteManagerInterface;
use Nebula\Theme\Model\Customer\SubmittedNote;
use Nebula\Theme\Observer\Adminhtml\SaveCustomerNote;
use PHPUnit\Framework\TestCase;

class SaveCustomerNoteTest extends TestCase
{
    public function testASubmittedNoteIsSavedOnTheSavedCustomer(): void
    {
        $manager = $this->createMock(CustomerNoteManagerInterface::class);
        $manager->expects(self::once())->method('save')->with(7, 'VAT exempt');

        $this->observe($manager, 'VAT exempt');
    }

    public function testNothingIsWrittenWhenThereIsNoEdit(): void
    {
        $manager = $this->createMock(CustomerNoteManagerInterface::class);
        $manager->expects(self::never())->method('save');

        $this->observe($manager, null);
    }

    private function observe(CustomerNoteManagerInterface $manager, ?string $note): void
    {
        $submitted = $this->createMock(SubmittedNote::class);
        $submitted->method('read')->willReturn($note);
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getId')->willReturn('7');

        (new SaveCustomerNote($submitted, $manager))->execute(new Observer([
            'customer' => $customer,
            'request' => $this->createMock(RequestInterface::class),
        ]));
    }
}
