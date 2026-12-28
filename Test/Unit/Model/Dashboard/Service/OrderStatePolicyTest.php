<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard\Service;

use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\Collection;
use Magento\Framework\DB\Select;
use Nebula\Theme\Model\Dashboard\Service\OrderStatePolicy;
use PHPUnit\Framework\TestCase;

class OrderStatePolicyTest extends TestCase
{
    public function testCanceledOrdersAreTheOnlyOnesExcluded(): void
    {
        $this->assertSame(Order::STATE_CANCELED, OrderStatePolicy::EXCLUDED_STATE);
    }

    public function testASelectExcludesTheStateOnTheGivenAlias(): void
    {
        $select = $this->createMock(Select::class);
        $select->expects($this->once())->method('where')->with('so.state <> ?', 'canceled');

        (new OrderStatePolicy())->filterSelect($select, 'so');
    }

    public function testACollectionExcludesTheState(): void
    {
        $collection = $this->createMock(Collection::class);
        $collection->expects($this->once())->method('addFieldToFilter')->with('state', ['neq' => 'canceled']);

        (new OrderStatePolicy())->filterCollection($collection);
    }
}
