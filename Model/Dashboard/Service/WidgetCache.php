<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard\Service;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Nebula\Theme\Api\V1\DashboardScopeInterface;

/**
 * Keeps the figures of a widget for five minutes.
 *
 * Admins share an entry, so check the ACL before reading one, and store figures only: no text in
 * the admin's language and no URLs with a secret key.
 */
class WidgetCache
{
    public const TAG = 'NEBULA_DASHBOARD';
    private const LIFETIME = 300;

    public function __construct(
        private readonly CacheInterface $cache,
        private readonly SerializerInterface $serializer,
    ) {
    }

    /**
     * @param string $figures Name of the figures, unique per query.
     * @param DashboardScopeInterface $scope
     * @param callable(): array<string, mixed> $load Runs when there is no entry.
     * @return array<string, mixed>
     */
    public function get(string $figures, DashboardScopeInterface $scope, callable $load): array
    {
        $storeIds = $scope->getStoreIds();
        if ($storeIds !== null) {
            sort($storeIds);
        }
        $key = 'nebula_dashboard_' . hash('sha256', (string) $this->serializer->serialize(
            [$figures, $scope->getPeriodDays(), $storeIds]
        ));

        $cached = $this->cache->load($key);
        if (is_string($cached) && $cached !== '') {
            $data = $this->serializer->unserialize($cached);
            if (is_array($data)) {
                return $data;
            }
        }

        $data = $load();
        $this->cache->save((string) $this->serializer->serialize($data), $key, [self::TAG], self::LIFETIME);

        return $data;
    }
}
