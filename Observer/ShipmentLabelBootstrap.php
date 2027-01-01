<?php

declare(strict_types=1);

namespace Nebula\Theme\Observer;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\LayoutInterface;
use Nebula\Theme\ViewModel\ShipmentLabels;

/**
 * Adds the RequireJS bootstrap back onto New Shipment and the shipment view, and only when the label
 * popup needs it.
 *
 * New Shipment was the last screen in the admin still loading RequireJS on every visit. What it was
 * loading it for is core's packaging dialog, which is reachable only through the "Create Shipping
 * Label" checkbox, which core renders only when the order's carrier can make labels. On a store
 * running flatrate, tablerate, freeshipping or instore that is never, so the whole bootstrap was
 * dead weight, in the same way the gift options panel was on Create Order in phase 4.
 *
 * So `adminhtml_order_shipment_new.xml` carries no RequireJS at all, and the scaffold lives in
 * `adminhtml_order_shipment_new_labels.xml`, added here when it is actually needed. A layout handle
 * is the only conditional mechanism available: the `<link src="requirejs/require.js"/>` goes in
 * `<head>`, and `Framework\View\Result\Page` decides between the real bootstrap and root.phtml's
 * shim by whether a block named `require.js` exists, neither of which a template can vary.
 *
 * This is the single documented RequireJS exception left in the admin, and it is a real one rather
 * than an unconverted screen: converting core's 919-line `order/packaging.js` cannot be verified
 * without live carrier credentials, and this project does not ship conversions it has not driven
 * end to end. See docs-repo:nebula-admin/modernization/requirejs/P5-P7-PLAN.md.
 */
class ShipmentLabelBootstrap implements ObserverInterface
{
    private const NEW_HANDLE = 'adminhtml_order_shipment_new';
    private const VIEW_HANDLE = 'adminhtml_order_shipment_view';
    private const LABEL_HANDLE = 'adminhtml_order_shipment_new_labels';

    public function __construct(
        private readonly ShipmentLabels $shipmentLabels,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function execute(Observer $observer): void
    {
        $layout = $observer->getData('layout');
        if (!$layout instanceof LayoutInterface) {
            return;
        }

        $update = $layout->getUpdate();
        $handles = $update->getHandles();
        $isView = in_array(self::VIEW_HANDLE, $handles, true);
        if (!$isView && !in_array(self::NEW_HANDLE, $handles, true)) {
            return;
        }

        if ($isView && !$this->authorization->isAllowed('Magento_Sales::shipment')) {
            return;
        }

        // Asked of the carrier, not of configuration, so a carrier that changes its own answer
        // changes this too. The shipment is already in the registry by now: the controller
        // initialises it before it asks for a page.
        if (!$this->shipmentLabels->canCreateShippingLabel()) {
            return;
        }

        $update->addHandle(self::LABEL_HANDLE);
    }
}
