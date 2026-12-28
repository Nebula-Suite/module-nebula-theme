<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard;

use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Nebula\Theme\Model\Dashboard\Service\MoneyFormatter;
use Nebula\Theme\Model\Dashboard\Service\OrderStatePolicy;
use Nebula\Theme\Model\Dashboard\Service\PeriodResolver;
use Nebula\Theme\Model\Dashboard\Service\StoreScope;

/**
 * The KPI cards: Lifetime Sales and Average Order for the `sales` metric, the period's Revenue,
 * Tax, Shipping and Quantity for `totals`. Only the chosen metric's query runs.
 */
class KpiCardsProvider
{
    public const METRIC_SALES = 'sales';
    public const METRIC_TOTALS = 'totals';

    public function __construct(
        private readonly OrderCollectionFactory $orderCollectionFactory,
        private readonly StoreScope $storeScope,
        private readonly OrderStatePolicy $orderStatePolicy,
        private readonly PeriodResolver $periodResolver,
        private readonly MoneyFormatter $moneyFormatter,
    ) {
    }

    /**
     * Build the payload for one metric. An unknown metric falls back to `sales`.
     *
     * @param string $metric METRIC_SALES or METRIC_TOTALS.
     * @param int $periodDays The totals window in days.
     * @param int|string $storeId A store view id, or empty for every store view.
     * @return array<string, mixed>
     */
    public function getData(string $metric = self::METRIC_SALES, int $periodDays = 30, int|string $storeId = ''): array
    {
        $metric = $metric === self::METRIC_TOTALS ? self::METRIC_TOTALS : self::METRIC_SALES;

        $data = [
            'metric' => $metric,
            'currency_code' => $this->moneyFormatter->currencyCode($storeId),
            'period_days' => $periodDays,
            'last_updated' => gmdate('c'),
        ];

        if ($metric === self::METRIC_TOTALS) {
            $period = $this->getTotals($this->periodResolver->lastDays($periodDays)->fromUtc, null, $storeId);
            $data['totals_cards'] = [
                'revenue' => round($period['revenue'], 2),
                'tax' => round($period['tax'], 2),
                'shipping' => round($period['shipping'], 2),
                'quantity' => (int) round($period['quantity']),
            ];

            return $data;
        }

        $lifetime = $this->getTotals(null, null, $storeId);
        $averageOrder = $lifetime['orders'] > 0
            ? ($lifetime['revenue'] / $lifetime['orders'])
            : 0.0;
        $data['sales_cards'] = [
            'lifetime_sales' => round($lifetime['revenue'], 2),
            'average_order' => round($averageOrder, 2),
        ];

        return $data;
    }

    /**
     * @return array{revenue: float, orders: int, tax: float, shipping: float, quantity: float}
     */
    private function getTotals(?string $fromUtc, ?string $toUtc, int|string $storeId): array
    {
        $collection = $this->orderCollectionFactory->create();
        $this->storeScope->filterCollection($collection, $storeId);

        $collection->addFieldToSelect([
            'entity_id',
            'base_grand_total',
            'base_tax_amount',
            'base_shipping_amount',
            'total_qty_ordered',
            'created_at',
        ]);
        $this->orderStatePolicy->filterCollection($collection);

        if ($fromUtc !== null && $fromUtc !== '') {
            $collection->addFieldToFilter('created_at', ['gteq' => $fromUtc]);
        }

        if ($toUtc !== null && $toUtc !== '') {
            $collection->addFieldToFilter('created_at', ['lt' => $toUtc]);
        }

        $revenue = 0.0;
        $orders = 0;
        $tax = 0.0;
        $shipping = 0.0;
        $quantity = 0.0;

        foreach ($collection as $order) {
            $orders++;
            $revenue += (float) $order->getData('base_grand_total');
            $tax += (float) $order->getData('base_tax_amount');
            $shipping += (float) $order->getData('base_shipping_amount');
            $quantity += (float) $order->getData('total_qty_ordered');
        }

        return [
            'revenue' => $revenue,
            'orders' => $orders,
            'tax' => $tax,
            'shipping' => $shipping,
            'quantity' => $quantity,
        ];
    }
}
