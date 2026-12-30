<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel\Dashboard;

use Magento\Framework\DataObject;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Theme\Api\V1\DashboardScopeInterface;
use Nebula\Theme\Model\Dashboard\SalesByStoreProvider;
use Nebula\Theme\Model\Dashboard\Service\MoneyFormatter;
use Nebula\Theme\Model\Dashboard\Service\WidgetScope;

/**
 * Total sales of a period per store view, with the share of each.
 */
class StoreSales implements ArgumentInterface
{
    private const MAX_ROWS = 10;

    public function __construct(
        private readonly WidgetScope $widgetScope,
        private readonly SalesFigures $figures,
        private readonly SalesByStoreProvider $salesByStore,
        private readonly StoreManagerInterface $storeManager,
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
     * @return list<array{name: string, amount: string, share: string, width: float}>|null `width` is a
     *     percentage. Empty without sales. Null when the admin may not see sales, or when there is only
     *     one store view and so nothing to compare.
     */
    public function getStores(DashboardScopeInterface $scope): ?array
    {
        $data = $this->figures->get('store_sales', $scope, $this->salesByStore->getData(...));
        if ($data === null || count($data['rows']) < 2) {
            return null;
        }
        $total = (float) $data['total_revenue'];
        if ($total <= 0.0) {
            return [];
        }

        $names = $this->names();
        $rows = [];
        foreach ($data['rows'] as $row) {
            $name = $row['store_id'] === null
                ? (string) __('Deleted store views')
                : $names[$row['store_id']] ?? $row['name'];
            $rows[] = [$name, (float) $row['revenue']];
        }
        if (count($rows) > self::MAX_ROWS) {
            $rest = array_splice($rows, self::MAX_ROWS - 1);
            $rows[] = [(string) __('%1 other store views', count($rest)), array_sum(array_column($rest, 1))];
        }

        return array_map(function (array $row) use ($scope, $total): array {
            [$name, $revenue] = $row;
            $share = round($revenue / $total * 100, 1);

            return [
                'name' => $name,
                'amount' => $this->moneyFormatter->format($revenue, $scope->getStoreIds()),
                'share' => $this->trend->number($share) . '%',
                'width' => min(100.0, max(0.0, $share)),
            ];
        }, $rows);
    }

    /**
     * Names by store view id, with the website in front in a shop with more than one.
     *
     * @return array<int, string>
     */
    private function names(): array
    {
        $websites = $this->storeManager->getWebsites();
        $names = [];
        /** @var Store $store */
        foreach ($this->storeManager->getStores() as $store) {
            $website = count($websites) > 1 ? $websites[$store->getWebsiteId()] ?? null : null;
            $names[(int) $store->getId()] = ($website === null ? '' : $website->getName() . ' · ')
                . $store->getName();
        }

        return $names;
    }
}
