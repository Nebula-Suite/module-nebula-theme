<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel\Dashboard;

use Magento\Framework\AuthorizationInterface;
use Nebula\Theme\Api\V1\DashboardScopeInterface;
use Nebula\Theme\Model\Dashboard\Service\WidgetCache;
use Psr\Log\LoggerInterface;

/**
 * Loads the sales figures of a widget. The right is checked before the cache, which admins share.
 */
class SalesFigures
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly WidgetCache $cache,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param string $name Name of the figures in the cache, unique per query.
     * @param DashboardScopeInterface $scope
     * @param callable(int, list<int>|null): array<string, mixed> $load Gets the days and the store view ids.
     * @return array<string, mixed>|null Null without the sales right, or when the figures fail to load.
     */
    public function get(string $name, DashboardScopeInterface $scope, callable $load): ?array
    {
        if (!$this->authorization->isAllowed(KpiTiles::ACL_SALES)) {
            return null;
        }

        try {
            return $this->cache->get(
                $name,
                $scope,
                static fn (): array => $load($scope->getPeriodDays(), $scope->getStoreIds())
            );
        } catch (\Throwable $e) {
            $this->logger->error('Dashboard figures failed', ['exception' => $e]);

            return null;
        }
    }
}
