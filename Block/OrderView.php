<?php

declare(strict_types=1);

namespace Nebula\Theme\Block;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Template;
use Magento\GiftMessage\Helper\Message as GiftMessageHelper;
use Magento\GiftMessage\Model\MessageFactory;
use Magento\Framework\View\Element\Template\Context;
use Magento\InventoryInStorePickupSalesApi\Model\IsStorePickupOrderInterface;
use Magento\Paypal\Model\Adminhtml\Express;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Helper\Data as SalesData;
use Magento\Sales\Helper\Reorder as ReorderHelper;
use Magento\Sales\Model\Config as SalesConfig;
use Magento\Sales\Model\Order;

class OrderView extends Template
{
    private ?OrderInterface $order = null;

    public function __construct(
        Context $context,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly FormKey $formKey,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly AuthorizationInterface $authorization,
        private readonly ReorderHelper $reorderHelper,
        private readonly IsStorePickupOrderInterface $isStorePickupOrder,
        private readonly GiftMessageHelper $giftMessageHelper,
        private readonly MessageFactory $giftMessageFactory,
        private readonly SalesConfig $salesConfig,
        private readonly Express $paypalExpress,
        private readonly SalesData $salesData,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->setTemplate('Nebula_Theme::order/view.phtml');
    }

    public function getOrder(): ?OrderInterface
    {
        if ($this->order === null) {
            $orderId = (int) $this->getRequest()->getParam('order_id');

            if ($orderId) {
                try {
                    $this->order = $this->orderRepository->get($orderId);
                } catch (\Exception $e) {
                    $this->order = null;
                }
            }
        }

        return $this->order;
    }

    public function getFormKeyValue(): string
    {
        return $this->formKey->getFormKey();
    }

    public function formatPrice(float|string|null $price): string
    {
        return $this->priceCurrency->format((float) $price, false, 2);
    }

    /**
     * Does the store config allow a gift message on this order?
     *
     * @return bool
     */
    public function canShowGiftMessage(): bool
    {
        $order = $this->getOrder();

        return $order instanceof Order
            && (bool) $this->giftMessageHelper->isMessagesAllowed('order', $order, $order->getStoreId());
    }

    /**
     * The order's gift message, empty strings when it has none.
     *
     * @return array{sender:string,recipient:string,message:string}
     */
    public function getGiftMessage(): array
    {
        $id = (int) $this->getOrder()?->getGiftMessageId();
        $message = $id ? $this->giftMessageFactory->create()->load($id) : null;

        return [
            'sender' => (string) $message?->getSender(),
            'recipient' => (string) $message?->getRecipient(),
            'message' => (string) $message?->getMessage(),
        ];
    }

    /**
     * Core's gift message save, the controller behind the order view's Save Gift Message.
     *
     * @return string
     */
    public function getGiftMessageSaveUrl(): string
    {
        return $this->getUrl(
            'sales/order_view_giftmessage/save',
            ['entity' => $this->getOrder()?->getEntityId(), 'type' => 'order']
        );
    }

    public function getBackUrl(): string
    {
        return $this->getUrl('sales/order/');
    }

    public function getInvoiceUrl(): string
    {
        return $this->getUrl('sales/order_invoice/start', ['order_id' => $this->getOrder()?->getEntityId()]);
    }

    public function canSendEmail(): bool
    {
        $order = $this->getOrder();

        return $order !== null
            && !$order->isCanceled()
            && $this->authorization->isAllowed('Magento_Sales::email');
    }

    /**
     * Whether the order allows it and the role holds Magento_Sales::invoice, as core's order view checks.
     *
     * @return bool
     */
    public function canInvoiceOrder(): bool
    {
        $order = $this->getOrder();

        return $order !== null
            && $this->authorization->isAllowed('Magento_Sales::invoice')
            && $order->canInvoice();
    }

    /**
     * Whether the order allows it and the role holds Magento_Sales::ship, as core's order view checks.
     *
     * @return bool
     */
    public function canShipOrder(): bool
    {
        $order = $this->getOrder();

        return $order !== null
            && $this->authorization->isAllowed('Magento_Sales::ship')
            && $order->canShip() && !$this->isPickupOrder();
    }

    /**
     * Whether the order allows it and the role holds Magento_Sales::creditmemo, as core's order view checks.
     *
     * @return bool
     */
    public function canCreditmemoOrder(): bool
    {
        $order = $this->getOrder();

        return $order !== null
            && $this->authorization->isAllowed('Magento_Sales::creditmemo')
            && $order->canCreditmemo();
    }

    /**
     * Whether the order allows it and the role holds Magento_Sales::cancel, as core's order view checks.
     *
     * @return bool
     */
    public function canCancelOrder(): bool
    {
        $order = $this->getOrder();

        return $order !== null
            && $this->authorization->isAllowed('Magento_Sales::cancel')
            && $order->canCancel();
    }

    /**
     * Whether the order allows it and the role holds Magento_Sales::hold, as core's order view checks.
     *
     * @return bool
     */
    public function canHoldOrder(): bool
    {
        $order = $this->getOrder();

        return $order !== null
            && $this->authorization->isAllowed('Magento_Sales::hold')
            && $order->canHold();
    }

    /**
     * Whether the order allows it and the role holds Magento_Sales::unhold, as core's order view checks.
     *
     * @return bool
     */
    public function canUnholdOrder(): bool
    {
        $order = $this->getOrder();

        return $order !== null
            && $this->authorization->isAllowed('Magento_Sales::unhold')
            && $order->canUnhold();
    }

    public function getEmailUrl(): string
    {
        return $this->getUrl('sales/order/email', ['order_id' => $this->getOrder()?->getEntityId()]);
    }

    public function getShipUrl(): string
    {
        // Shipment admin controllers register under the `adminhtml` route id
        // (Magento_Shipping/etc/adminhtml/routes.xml), not `sales`. Using `sales`
        // here 404s the Ship button.
        return $this->getUrl('adminhtml/order_shipment/start', ['order_id' => $this->getOrder()?->getEntityId()]);
    }

    public function getCreditMemoUrl(): string
    {
        return $this->getUrl('sales/order_creditmemo/start', ['order_id' => $this->getOrder()?->getEntityId()]);
    }

    public function getCancelUrl(): string
    {
        return $this->getUrl('sales/*/cancel', ['order_id' => $this->getOrder()?->getEntityId()]);
    }

    /**
     * Whether the order is a store pickup order the admin may tell is ready, as core's button does.
     * Core also drops Ship for these orders: the notify action creates the shipment itself.
     *
     * @return bool
     */
    public function isPickupOrder(): bool
    {
        $order = $this->getOrder();

        return $order !== null
            && !$order->isCanceled()
            && $order->getState() !== Order::STATE_CLOSED
            && $this->authorization->isAllowed('Magento_Sales::emails')
            && $this->isStorePickupOrder->execute((int) $order->getEntityId());
    }

    public function getNotifyPickupUrl(): string
    {
        return $this->getUrl('sales/*/notifyPickup', ['order_id' => $this->getOrder()?->getEntityId()]);
    }

    public function getHoldUrl(): string
    {
        return $this->getUrl('sales/*/hold', ['order_id' => $this->getOrder()?->getEntityId()]);
    }

    public function getUnholdUrl(): string
    {
        return $this->getUrl('sales/*/unhold', ['order_id' => $this->getOrder()?->getEntityId()]);
    }

    /**
     * Void an authorised-but-uncaptured payment. Gated on the invoice ACL rather
     * than a void-specific one, matching core: voiding is the inverse of taking
     * the money, so it belongs to whoever may invoice.
     */
    public function canVoidPayment(): bool
    {
        $order = $this->getOrder();

        return $order !== null
            && $this->authorization->isAllowed('Magento_Sales::invoice')
            && $order->canVoidPayment();
    }

    public function getVoidPaymentUrl(): string
    {
        return $this->getUrl('sales/*/voidPayment', ['order_id' => $this->getOrder()?->getEntityId()]);
    }

    /**
     * PayPal Express orders placed with the "Order" action that hold no authorisation yet, under the
     * same conditions as core's Authorize button.
     *
     * @return bool
     */
    public function canAuthorizePayment(): bool
    {
        $order = $this->getOrder();
        $payment = $order instanceof Order ? $order->getPayment() : null;

        return $payment instanceof Order\Payment
            && $this->authorization->isAllowed('Magento_Paypal::authorization')
            && !$order->canUnhold()
            && !$order->isPaymentReview()
            && !$order->isCanceled()
            && !in_array($order->getState(), [Order::STATE_COMPLETE, Order::STATE_CLOSED], true)
            && $this->paypalExpress->isOrderAuthorizationAllowed($payment);
    }

    public function getAuthorizePaymentUrl(): string
    {
        return $this->getUrl('paypal/express/authorization', ['order_id' => $this->getOrder()?->getEntityId()]);
    }

    /**
     * Accept / Deny, shown only while a gateway holds the order in review
     * (PayPal fraud filters and similar). Rare, but the one moment an admin
     * cannot do the job anywhere else.
     */
    public function canReviewPayment(): bool
    {
        $order = $this->getOrder();

        return $order !== null
            && $this->authorization->isAllowed('Magento_Sales::review_payment')
            && $order->canReviewPayment();
    }

    /**
     * Ask the gateway where the review got to, for the gateways that answer.
     * Separate from canReviewPayment: an order can be updatable without being
     * acceptable, and vice versa.
     */
    public function canFetchPaymentReviewUpdate(): bool
    {
        $order = $this->getOrder();

        return $order !== null
            && $this->authorization->isAllowed('Magento_Sales::review_payment')
            && $order->canFetchPaymentReviewUpdate();
    }

    public function getReviewPaymentUrl(string $action): string
    {
        return $this->getUrl(
            'sales/*/reviewPayment',
            ['order_id' => $this->getOrder()?->getEntityId(), 'action' => $action]
        );
    }

    /**
     * Edit link for one of the order's addresses. Empty when the admin may not
     * edit orders, so the caller can simply print it.
     */
    public function getAddressEditUrl(?\Magento\Sales\Api\Data\OrderAddressInterface $address): string
    {
        if ($address === null || !$this->authorization->isAllowed('Magento_Sales::actions_edit')) {
            return '';
        }

        return $this->getUrl('sales/order/address', ['address_id' => $address->getId()]);
    }

    /**
     * Whether the order allows it and the role may both edit and create orders. Core's order view asks for the
     * edit right alone, but the New Order controllers an edit runs on require the create right.
     *
     * @return bool
     */
    public function canEditOrder(): bool
    {
        $order = $this->getOrder();

        return $order !== null
            && $this->authorization->isAllowed('Magento_Sales::actions_edit')
            && $this->authorization->isAllowed('Magento_Sales::create')
            && $order->canEdit();
    }

    /**
     * Core's start of an order edit: it opens New Order filled with this order.
     *
     * @return string
     */
    public function getEditUrl(): string
    {
        return $this->getUrl('sales/order_edit/start', ['order_id' => $this->getOrder()?->getEntityId()]);
    }

    /**
     * Core's warning before an edit. It names the product types New Order cannot carry over, if any.
     *
     * @return string
     */
    public function getEditMessage(): string
    {
        $order = $this->getOrder();
        $types = $order instanceof Order
            ? array_keys($order->getResource()->aggregateProductsByTypes(
                $order->getId(),
                $this->salesConfig->getAvailableProductTypes(),
                false
            ))
            : [];

        if ($types !== []) {
            return (string) __(
                'This order contains (%1) items and therefore cannot be edited through the admin interface. '
                . 'If you wish to continue editing, the (%2) items will be removed, '
                . ' the order will be canceled and a new order will be placed.',
                implode(', ', $types),
                implode(', ', $types)
            );
        }

        return (string) __('Are you sure? This order will be canceled and a new one will be created instead.');
    }

    public function canReorder(): bool
    {
        $order = $this->getOrder();

        return $order !== null
            && $this->authorization->isAllowed('Magento_Sales::reorder')
            && $this->reorderHelper->isAllowed($order->getStore())
            && $order->canReorderIgnoreSalable();
    }

    public function getReorderUrl(): string
    {
        return $this->getUrl('sales/order_create/reorder', ['order_id' => $this->getOrder()?->getEntityId()]);
    }

    public function canAddComment(): bool
    {
        $order = $this->getOrder();

        return $order !== null
            && $this->authorization->isAllowed('Magento_Sales::comment')
            && $order->canComment();
    }

    public function canNotifyCustomer(): bool
    {
        $order = $this->getOrder();

        return $order !== null
            && $this->authorization->isAllowed('Magento_Sales::email')
            && $this->salesData->canSendOrderCommentEmail($order->getStore()->getId());
    }

    public function getCommentUrl(): string
    {
        return $this->getUrl('sales/order/addComment', ['order_id' => $this->getOrder()?->getEntityId()]);
    }

    public function getStatusLabel(): string
    {
        $order = $this->getOrder();

        return $order ? (string) $order->getStatusLabel() : '';
    }

    /**
     * A tone, not a hue pair.
     *
     * Warning is "waiting on someone", which is what an order that is new, unpaid, under review
     * or on hold has in common. Muted is "nothing left to do", which `closed` shares with a state
     * this map does not recognise. The two that are neither read as themselves: `processing` is
     * running, `complete` went well, `canceled` did not.
     *
     * @return string
     */
    public function getStatusChipModifier(): string
    {
        $order = $this->getOrder();

        if (!$order) {
            return 'nebula-chip--muted';
        }

        return match ($order->getState()) {
            'new', 'pending_payment', 'payment_review', 'holded' => 'nebula-chip--warning',
            'processing' => 'nebula-chip--info',
            'complete' => 'nebula-chip--ok',
            'canceled' => 'nebula-chip--error',
            default => 'nebula-chip--muted',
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
            return (string) $this->getOrder()?->getPayment()?->getMethodInstance()?->getTitle();
        } catch (\Exception $e) {
            return (string) ($this->getOrder()?->getPayment()?->getMethod() ?? '');
        }
    }
}
