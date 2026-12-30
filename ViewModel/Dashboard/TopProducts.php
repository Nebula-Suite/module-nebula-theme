<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel\Dashboard;

use Magento\Framework\DataObject;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Theme\Api\V1\DashboardScopeInterface;
use Nebula\Theme\Model\Dashboard\BestsellersStatsProvider;
use Nebula\Theme\Model\Dashboard\Service\MoneyFormatter;
use Nebula\Theme\Model\Dashboard\Service\WidgetScope;

/**
 * The products that sold the most pieces in a period.
 */
class TopProducts implements ArgumentInterface
{
    private const LIMIT = 5;

    public function __construct(
        private readonly WidgetScope $widgetScope,
        private readonly SalesFigures $figures,
        private readonly BestsellersStatsProvider $bestsellers,
        private readonly MoneyFormatter $moneyFormatter,
        private readonly Trend $trend,
    ) {
    }

    /**
     * @param DataObject $block Its `period_days` and `store_ids` win over the page's scope.
     * @return DashboardScopeInterface
     */
    public function getScope(DataObject $block): DashboardScopeInterface
    {
        return $this->widgetScope->forBlock($block);
    }

    /**
     * @param DashboardScopeInterface $scope
     * @return list<array{initial: string, name: string, sku: string, amount: string, sold: string}>|null
     *     Null when the admin may not see sales.
     */
    public function getProducts(DashboardScopeInterface $scope): ?array
    {
        $data = $this->figures->get(
            'top_products',
            $scope,
            fn (int $days, ?array $storeIds): array => $this->bestsellers->getData(self::LIMIT, $days, $storeIds)
        );
        if ($data === null) {
            return null;
        }

        return array_map(fn (array $row): array => [
            'initial' => mb_strtoupper(mb_substr(trim($row['name']), 0, 1)),
            'name' => $row['name'],
            'sku' => $row['sku'],
            'amount' => $this->moneyFormatter->format((float) $row['revenue'], $scope->getStoreIds()),
            'sold' => (string) __('%1 sold', $this->trend->number($row['qty_ordered'])),
        ], array_values($data['rows']));
    }
}
