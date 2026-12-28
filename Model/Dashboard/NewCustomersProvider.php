<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard;

use Magento\Framework\App\ResourceConnection;
use Nebula\Theme\Model\Dashboard\Service\PeriodResolver;
use Nebula\Theme\Model\Dashboard\Service\StoreScope;

/**
 * Customer registrations in a period, in the shape the `number` display type reads.
 */
class NewCustomersProvider
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly StoreScope $storeScope,
        private readonly PeriodResolver $periodResolver,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(int $periodDays = 30, int|string $storeId = ''): array
    {
        $period = $this->periodResolver->lastDays($periodDays);
        $previousPeriod = $this->periodResolver->previous($period);
        $current = $this->countBetween($period->fromUtc, null, $storeId);
        $previous = $this->countBetween($previousPeriod->fromUtc, $previousPeriod->toUtc, $storeId);

        return [
            'value' => number_format($current),
            'label' => (string) __('New customers in %1 days', $periodDays),
            // A previous period of zero has no percentage: any growth from nothing is infinite, and
            // "+100%" would be a made-up number rather than a small one.
            'delta_pct' => $previous > 0 ? round((($current - $previous) / $previous) * 100, 1) : null,
            'footnote' => (string) __('Compared with the %1 days before that.', $periodDays),
        ];
    }

    /**
     * @param int|string $storeId A store view id, or '' for every store view.
     */
    private function countBetween(string $from, ?string $to, int|string $storeId): int
    {
        $connection = $this->resourceConnection->getConnection();

        $select = $connection->select();
        $select
            ->from(['c' => $this->resourceConnection->getTableName('customer_entity')], ['count' => 'COUNT(*)'])
            ->where('c.created_at >= ?', $from);

        if ($to !== null) {
            $select->where('c.created_at < ?', $to);
        }

        // customer_entity.store_id is the store the account was created in. '' is every store view;
        // 0 is the admin store and never becomes a filter, which also means a scoped count excludes
        // accounts an admin created by hand — correct for "new customers in the German store".
        $this->storeScope->filterSelect($select, 'c.store_id', $storeId);

        return (int) $connection->fetchOne($select);
    }
}
