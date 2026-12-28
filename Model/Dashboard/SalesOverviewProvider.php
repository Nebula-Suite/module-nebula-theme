<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard;

use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Nebula\Theme\Model\Dashboard\Service\MoneyFormatter;
use Nebula\Theme\Model\Dashboard\Service\OrderStatePolicy;
use Nebula\Theme\Model\Dashboard\Service\Period;
use Nebula\Theme\Model\Dashboard\Service\PeriodResolver;
use Nebula\Theme\Model\Dashboard\Service\StoreScope;

class SalesOverviewProvider
{
    public function __construct(
        private readonly OrderCollectionFactory $orderCollectionFactory,
        private readonly StoreScope $storeScope,
        private readonly OrderStatePolicy $orderStatePolicy,
        private readonly PeriodResolver $periodResolver,
        private readonly MoneyFormatter $moneyFormatter,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(int $periodDays = 30, int|string $storeId = ''): array
    {
        $period = $this->periodResolver->lastDays($periodDays);
        $previous = $this->periodResolver->previous($period);
        $today = $this->periodResolver->lastDays(1);

        $currentTotals = $this->getTotals($period, $storeId);
        $previousTotals = $this->getTotals($previous, $storeId);
        $todayTotals = $this->getTotals($today, $storeId);

        $averageOrderValue = $currentTotals['orders'] > 0
            ? $currentTotals['revenue'] / $currentTotals['orders']
            : 0.0;

        return [
            'currency_code' => $this->moneyFormatter->currencyCode($storeId),
            'period_days' => $periodDays,
            'last_updated' => gmdate('c'),
            'summary' => [
                'revenue' => round($currentTotals['revenue'], 2),
                'orders' => $currentTotals['orders'],
                'avg_order_value' => round($averageOrderValue, 2),
                'today_orders' => $todayTotals['orders'],
                'delta_revenue_pct' => round($this->calculateDeltaPercent($currentTotals['revenue'], $previousTotals['revenue']), 1),
                'delta_orders_pct' => round($this->calculateDeltaPercent((float) $currentTotals['orders'], (float) $previousTotals['orders']), 1),
            ],
            'trend' => $this->getTrend($period, $storeId),
        ];
    }

    /**
     * @return array{revenue: float, orders: int}
     */
    private function getTotals(Period $period, int|string $storeId): array
    {
        $collection = $this->orderCollectionFactory->create();
        $this->storeScope->filterCollection($collection, $storeId);

        $collection->addFieldToSelect(['entity_id', 'base_grand_total']);
        $this->orderStatePolicy->filterCollection($collection);
        $collection->addFieldToFilter('created_at', ['gteq' => $period->fromUtc]);

        if ($period->toUtc !== null) {
            $collection->addFieldToFilter('created_at', ['lt' => $period->toUtc]);
        }

        $revenue = 0.0;
        $orders = 0;
        foreach ($collection as $order) {
            $orders++;
            $revenue += (float) $order->getData('base_grand_total');
        }

        return [
            'revenue' => $revenue,
            'orders' => $orders,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getTrend(Period $period, int|string $storeId): array
    {
        $trendByDate = [];
        foreach ($period->localDays() as $day) {
            $dateKey = $day->format('Y-m-d');
            $trendByDate[$dateKey] = [
                'date' => $dateKey,
                'label' => $day->format('M j'),
                'revenue' => 0.0,
                'orders' => 0,
            ];
        }

        $collection = $this->orderCollectionFactory->create();
        $collection->addFieldToSelect(['base_grand_total', 'created_at']);
        $this->orderStatePolicy->filterCollection($collection);
        $collection->addFieldToFilter('created_at', ['gteq' => $period->fromUtc]);
        $this->storeScope->filterCollection($collection, $storeId);

        foreach ($collection as $order) {
            $dateKey = $this->periodResolver->localDay((string) $order->getData('created_at'));
            if ($dateKey === null || !isset($trendByDate[$dateKey])) {
                continue;
            }

            $trendByDate[$dateKey]['orders']++;
            $trendByDate[$dateKey]['revenue'] += (float) $order->getData('base_grand_total');
        }

        return array_values(array_map(static function (array $row): array {
            $row['revenue'] = round((float) $row['revenue'], 2);
            $row['orders'] = (int) $row['orders'];
            return $row;
        }, $trendByDate));
    }

    private function calculateDeltaPercent(float $current, float $previous): float
    {
        if ($previous <= 0.0) {
            return $current > 0.0 ? 100.0 : 0.0;
        }

        return (($current - $previous) / $previous) * 100.0;
    }
}
