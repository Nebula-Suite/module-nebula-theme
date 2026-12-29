<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderAddressRepositoryInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Nebula\Component\Api\V1\DataProviderInterface;

/**
 * Loads one sales order address for the edit-order-address form.
 *
 * The keys are the raw address columns, because `Order\AddressSave` reads a
 * flat POST straight into `$address->addData()` and the snippet emits the
 * attribute codes as input names. `street` comes back as the model's exploded
 * array so the template can fill one input per line.
 *
 * Three keys are computed rather than stored. `store_id` is the order's store,
 * which the VAT check needs to pick the customer group. `page_title` is the heading, which
 * needs the order's increment id and the address type, the same sentence core's
 * container builds in `getHeaderText()`. `parent_id` is already a column and is
 * what Back uses to return to the order rather than to the order grid.
 */
class OrderAddressProvider implements DataProviderInterface
{
    public function __construct(
        private readonly OrderAddressRepositoryInterface $addressRepository,
        private readonly OrderRepositoryInterface $orderRepository
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $entityId = $params['entityId'] ?? null;

        if ($entityId === null || $entityId === '') {
            return [];
        }

        try {
            $address = $this->addressRepository->get((int) $entityId);
        } catch (\Throwable) {
            return [];
        }

        $data = $address->getData();
        $data['street'] = $address->getStreet();
        $order = $this->order((int) $address->getParentId());
        $data['store_id'] = $order?->getStoreId();
        $data['page_title'] = $this->title($address, $order);

        return $data;
    }

    private function order(int $orderId): ?OrderInterface
    {
        try {
            return $this->orderRepository->get($orderId);
        } catch (\Throwable) {
            return null;
        }
    }

    private function title(object $address, ?OrderInterface $order): string
    {
        $type = $address->getAddressType() === 'shipping' ? __('Shipping') : __('Billing');

        if ($order === null) {
            return (string) __('Edit Order %1 Address', $type);
        }

        return (string) __('Edit Order %1 %2 Address', (string) $order->getIncrementId(), $type);
    }
}
