<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard\Service;

use Magento\Framework\App\RequestInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Theme\Api\V1\DashboardScopeInterface;

/**
 * The scope in the page URL: the period of the scope bar, and the `store`, `website` or `group`
 * that Magento's store switcher sets. Anything unknown falls back to the default.
 */
class RequestScope implements DashboardScopeInterface
{
    public const PARAM_PERIOD = 'dashboard_period';
    public const PERIODS = [7, 30, 90, 365];
    public const DEFAULT_PERIOD = 30;

    public function __construct(
        private readonly RequestInterface $request,
        private readonly StoreManagerInterface $storeManager,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getPeriodDays(): int
    {
        $days = $this->id(self::PARAM_PERIOD);

        return in_array($days, self::PERIODS, true) ? $days : self::DEFAULT_PERIOD;
    }

    /**
     * @inheritDoc
     */
    public function getStoreIds(): ?array
    {
        $stores = $this->storeManager->getStores();
        $storeId = $this->id('store');
        if ($storeId > 0) {
            return isset($stores[$storeId]) ? [$storeId] : null;
        }

        $websiteId = $this->id('website');
        if ($websiteId > 0) {
            return isset($this->storeManager->getWebsites()[$websiteId])
                ? $this->idsWhere($stores, static fn (StoreInterface $store): bool
                    => (int) $store->getWebsiteId() === $websiteId)
                : null;
        }

        $groupId = $this->id('group');

        return isset($this->storeManager->getGroups()[$groupId])
            ? $this->idsWhere($stores, static fn (StoreInterface $store): bool
                => (int) $store->getStoreGroupId() === $groupId)
            : null;
    }

    /**
     * @param array<int, StoreInterface> $stores
     * @param callable(StoreInterface): bool $matches
     * @return list<int>
     */
    private function idsWhere(array $stores, callable $matches): array
    {
        return array_map('intval', array_keys(array_filter($stores, $matches)));
    }

    private function id(string $param): int
    {
        $value = $this->request->getParam($param);

        return is_scalar($value) ? (int) $value : 0;
    }
}
