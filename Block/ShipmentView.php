<?php

declare(strict_types=1);

namespace Nebula\Theme\Block;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Api\Data\ShipmentInterface;
use Magento\Sales\Api\ShipmentRepositoryInterface;

class ShipmentView extends Template
{
    private ?ShipmentInterface $shipment = null;

    public function __construct(
        Context $context,
        private readonly ShipmentRepositoryInterface $shipmentRepository,
        private readonly FormKey $formKey,
        private readonly AuthorizationInterface $authorization,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->setTemplate('Nebula_Theme::shipment/view.phtml');
    }

    public function getShipment(): ?ShipmentInterface
    {
        if ($this->shipment === null) {
            $shipmentId = (int) $this->getRequest()->getParam('shipment_id');

            if ($shipmentId) {
                try {
                    $this->shipment = $this->shipmentRepository->get($shipmentId);
                } catch (\Exception $e) {
                    $this->shipment = null;
                }
            }
        }

        return $this->shipment;
    }

    public function canSendEmail(): bool
    {
        return $this->getShipment() !== null
            && $this->authorization->isAllowed('Magento_Sales::emails');
    }

    /**
     * Core's createLabel controller asks for the same right.
     *
     * @return bool
     */
    public function canManageShippingLabel(): bool
    {
        return $this->authorization->isAllowed('Magento_Sales::shipment');
    }

    public function getPrintLabelUrl(): string
    {
        return $this->getUrl(
            'adminhtml/order_shipment/printLabel',
            ['shipment_id' => $this->getShipment()?->getEntityId()]
        );
    }

    public function getEmailUrl(): string
    {
        return $this->getUrl('adminhtml/order_shipment/email', ['shipment_id' => $this->getShipment()?->getEntityId()]);
    }

    /**
     * Core's button checks no right, its controller requires Magento_Sales::shipment.
     *
     * @return bool
     */
    public function canPrint(): bool
    {
        return $this->getShipment() !== null
            && $this->authorization->isAllowed('Magento_Sales::shipment');
    }

    public function getPrintUrl(): string
    {
        return $this->getUrl('sales/shipment/print', ['shipment_id' => $this->getShipment()?->getEntityId()]);
    }

    public function getFormKeyValue(): string
    {
        return $this->formKey->getFormKey();
    }

    public function getBackUrl(): string
    {
        return $this->getUrl('sales/shipment/');
    }

    public function getOrderUrl(): string
    {
        return $this->getUrl('sales/order/view', ['order_id' => $this->getShipment()?->getOrderId()]);
    }

    public function getFormattedAddress(\Magento\Sales\Api\Data\OrderAddressInterface $address): string
    {
        $parts = array_filter([
            $address->getFirstname() . ' ' . $address->getLastname(),
            $address->getCompany(),
            implode(', ', $address->getStreet() ?? []),
            $address->getCity() . ', ' . $address->getRegion() . ' ' . $address->getPostcode(),
            $address->getCountryId(),
            'T: ' . $address->getTelephone(),
        ]);

        return implode("\n", $parts);
    }
}
