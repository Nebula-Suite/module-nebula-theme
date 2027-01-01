<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Observer;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\View\Layout\ProcessorInterface;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Observer\ShipmentLabelBootstrap;
use Nebula\Theme\ViewModel\ShipmentLabels;

/**
 * The last RequireJS bootstrap in the admin, and the three ways it must not fire.
 *
 * This observer is on `layout_load_before`, which means it runs on EVERY admin page. Adding the
 * handle where it does not belong would put core's AMD stack back onto an unrelated screen, and
 * that failure is invisible until someone reads a network tab. So the handle check comes before the
 * carrier check, and the carrier check comes before the handle is added.
 */
class ShipmentLabelBootstrapTest extends TestCase
{
    private const LABEL_HANDLE = 'adminhtml_order_shipment_new_labels';

    public function testItAddsTheHandleOnNewShipmentWithALabelCapableCarrier(): void
    {
        $update = $this->createMock(ProcessorInterface::class);
        $update->method('getHandles')->willReturn(['adminhtml_order_shipment_new']);
        $update->expects(self::once())->method('addHandle')->with(self::LABEL_HANDLE);

        $this->observerFor($update, true)->execute(new Observer(['layout' => $this->layoutFor($update)]));
    }

    /**
     * The default install: flatrate ships the order, so the page renders with no RequireJS at all.
     */
    public function testItDoesNotAddTheHandleWhenTheCarrierCannotMakeLabels(): void
    {
        $update = $this->createMock(ProcessorInterface::class);
        $update->method('getHandles')->willReturn(['adminhtml_order_shipment_new']);
        $update->expects(self::never())->method('addHandle');

        $this->observerFor($update, false)->execute(new Observer(['layout' => $this->layoutFor($update)]));
    }

    /**
     * Every other page in the admin. The handle check has to come first: the carrier question reads
     * the registry and is pointless anywhere but this screen.
     */
    public function testItIgnoresEveryOtherPage(): void
    {
        $update = $this->createMock(ProcessorInterface::class);
        $update->method('getHandles')->willReturn(['sales_order_view', 'default']);
        $update->expects(self::never())->method('addHandle');

        $this->observerFor($update, true)->execute(new Observer(['layout' => $this->layoutFor($update)]));
    }

    public function testItAddsTheHandleOnTheShipmentViewForARoleThatMayShip(): void
    {
        $update = $this->createMock(ProcessorInterface::class);
        $update->method('getHandles')->willReturn(['adminhtml_order_shipment_view']);
        $update->expects(self::once())->method('addHandle')->with(self::LABEL_HANDLE);

        $this->observerFor($update, true)->execute(new Observer(['layout' => $this->layoutFor($update)]));
    }

    public function testItDoesNotAddTheHandleOnTheShipmentViewWithoutTheRight(): void
    {
        $update = $this->createMock(ProcessorInterface::class);
        $update->method('getHandles')->willReturn(['adminhtml_order_shipment_view']);
        $update->expects(self::never())->method('addHandle');

        $this->observerFor($update, true, false)->execute(new Observer(['layout' => $this->layoutFor($update)]));
    }

    public function testAnEventWithoutALayoutIsNotAnError(): void
    {
        $labels = $this->createStub(ShipmentLabels::class);
        $labels->method('canCreateShippingLabel')->willReturn(true);

        (new ShipmentLabelBootstrap($labels, $this->createStub(AuthorizationInterface::class)))->execute(new Observer([]));

        $this->expectNotToPerformAssertions();
    }

    private function layoutFor(ProcessorInterface $update): LayoutInterface
    {
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getUpdate')->willReturn($update);

        return $layout;
    }

    private function observerFor(
        ProcessorInterface $update,
        bool $canCreateLabel,
        bool $mayShip = true
    ): ShipmentLabelBootstrap {
        $labels = $this->createStub(ShipmentLabels::class);
        $labels->method('canCreateShippingLabel')->willReturn($canCreateLabel);

        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($mayShip);

        return new ShipmentLabelBootstrap($labels, $authorization);
    }
}
