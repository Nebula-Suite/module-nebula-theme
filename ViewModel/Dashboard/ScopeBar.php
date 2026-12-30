<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel\Dashboard;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Theme\Api\V1\DashboardScopeInterface;
use Nebula\Theme\Model\Dashboard\Service\RequestScope;

/**
 * The bar above the dashboard widgets that sets their period. The store views come from Magento's
 * store switcher, which the theme places in the same bar.
 */
class ScopeBar implements ArgumentInterface
{
    private const STORE_PARAMS = ['store', 'website', 'group'];

    public function __construct(
        private readonly DashboardScopeInterface $scope,
        private readonly RequestInterface $request,
    ) {
    }

    /**
     * @return list<array{value: int, label: string, selected: bool}>
     */
    public function getPeriodOptions(): array
    {
        $selected = $this->scope->getPeriodDays();

        return array_map(static fn (int $days): array => [
            'value' => $days,
            'label' => (string) __('Last %1 days', $days),
            'selected' => $days === $selected,
        ], RequestScope::PERIODS);
    }

    /**
     * The store selection of the page, which picking a period has to keep.
     *
     * @return array<string, int>
     */
    public function getStoreParams(): array
    {
        $params = [];
        foreach (self::STORE_PARAMS as $name) {
            $value = $this->request->getParam($name);
            if (is_scalar($value) && (int) $value > 0) {
                $params[$name] = (int) $value;
            }
        }

        return $params;
    }
}
