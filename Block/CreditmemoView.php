<?php

declare(strict_types=1);

namespace Nebula\Theme\Block;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Api\CreditmemoRepositoryInterface;
use Magento\Sales\Api\Data\CreditmemoInterface;

class CreditmemoView extends Template
{
    private ?CreditmemoInterface $creditmemo = null;

    public function __construct(
        Context $context,
        private readonly CreditmemoRepositoryInterface $creditmemoRepository,
        private readonly FormKey $formKey,
        private readonly AuthorizationInterface $authorization,
        private readonly PriceCurrencyInterface $priceCurrency,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->setTemplate('Nebula_Theme::creditmemo/view.phtml');
    }

    public function getCreditmemo(): ?CreditmemoInterface
    {
        if ($this->creditmemo === null) {
            $creditmemoId = (int) $this->getRequest()->getParam('creditmemo_id');

            if ($creditmemoId) {
                try {
                    $this->creditmemo = $this->creditmemoRepository->get($creditmemoId);
                } catch (\Exception $e) {
                    $this->creditmemo = null;
                }
            }
        }

        return $this->creditmemo;
    }

    public function canSendEmail(): bool
    {
        return $this->getCreditmemo() !== null
            && $this->authorization->isAllowed('Magento_Sales::emails');
    }

    public function getEmailUrl(): string
    {
        $document = $this->getCreditmemo();

        return $this->getUrl('sales/*/email', [
            'order_id' => $document?->getOrderId(),
            'creditmemo_id' => $document?->getEntityId(),
        ]);
    }

    /**
     * Core's button checks no right, its controller requires Magento_Sales::sales_creditmemo.
     *
     * @return bool
     */
    public function canPrint(): bool
    {
        return $this->getCreditmemo() !== null
            && $this->authorization->isAllowed('Magento_Sales::sales_creditmemo');
    }

    public function getPrintUrl(): string
    {
        return $this->getUrl('sales/creditmemo/print', ['creditmemo_id' => $this->getCreditmemo()?->getEntityId()]);
    }

    public function getFormKeyValue(): string
    {
        return $this->formKey->getFormKey();
    }

    public function formatPrice(float|string|null $price): string
    {
        return $this->priceCurrency->format((float) $price, false, 2);
    }

    public function getBackUrl(): string
    {
        return $this->getUrl('sales/creditmemo/');
    }

    public function getOrderUrl(): string
    {
        return $this->getUrl('sales/order/view', ['order_id' => $this->getCreditmemo()?->getOrderId()]);
    }

    /**
     * A tone, not a hue pair. Same five as every other chip in the admin.
     *
     * @return string
     */
    public function getStateChipModifier(): string
    {
        return match ((int) $this->getCreditmemo()?->getState()) {
            \Magento\Sales\Model\Order\Creditmemo::STATE_OPEN => 'nebula-chip--warning',
            \Magento\Sales\Model\Order\Creditmemo::STATE_REFUNDED => 'nebula-chip--ok',
            \Magento\Sales\Model\Order\Creditmemo::STATE_CANCELED => 'nebula-chip--error',
            default => 'nebula-chip--muted',
        };
    }

    public function getStateLabel(): string
    {
        return match ((int) $this->getCreditmemo()?->getState()) {
            \Magento\Sales\Model\Order\Creditmemo::STATE_OPEN => (string) __('Pending'),
            \Magento\Sales\Model\Order\Creditmemo::STATE_REFUNDED => (string) __('Refunded'),
            \Magento\Sales\Model\Order\Creditmemo::STATE_CANCELED => (string) __('Canceled'),
            default => (string) __('Unknown'),
        };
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

    public function getPaymentMethodTitle(): string
    {
        try {
            return (string) $this->getCreditmemo()?->getOrder()?->getPayment()?->getMethodInstance()?->getTitle();
        } catch (\Exception $e) {
            return (string) ($this->getCreditmemo()?->getOrder()?->getPayment()?->getMethod() ?? '');
        }
    }
}
