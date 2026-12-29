<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard;

use Magento\Framework\App\ResourceConnection;
use Nebula\Theme\Model\Dashboard\Service\DailyFigures;
use Nebula\Theme\Model\Dashboard\Service\PeriodResolver;
use Nebula\Theme\Model\Dashboard\Service\StoreScope;

/**
 * Customer registrations in a period, in the shape the `number` display type reads, and per day.
 */
class NewCustomersProvider
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly StoreScope $storeScope,
        private readonly PeriodResolver $periodResolver,
        private readonly DailyFigures $dailyFigures,
    ) {
    }

    /**
     * @param int $periodDays
     * @param int|string|array<int|string>|null $storeIds Null for every store view, one id or a list.
     * @return array<string, mixed>
     */
    public function getData(int $periodDays = 30, int|string|array|null $storeIds = null): array
    {
        $select = $this->resourceConnection->getConnection()->select();
        $select->from(
            ['c' => $this->resourceConnection->getTableName('customer_entity')],
            ['customers' => new \Zend_Db_Expr('COUNT(*)')]
        );
        // customer_entity.store_id is the store the account was created in, and 0 for accounts an
        // admin created by hand. Those count for every store view together, not for one of them.
        $this->storeScope->filterSelect($select, 'c.store_id', $storeIds);

        $days = $this->dailyFigures->fetch(
            $select,
            'c.created_at',
            $this->periodResolver->lastDays($periodDays, $storeIds),
            ['customers' => 0]
        );
        $current = (int) array_sum(array_column($days['current'], 'customers'));
        $previous = (int) array_sum(array_column($days['previous'], 'customers'));

        return [
            'value' => number_format($current),
            'label' => (string) __('New customers in %1 days', $periodDays),
            // A previous period of zero has no percentage: any growth from nothing is infinite, and
            // "+100%" would be a made-up number rather than a small one.
            'delta_pct' => $previous > 0 ? round((($current - $previous) / $previous) * 100, 1) : null,
            'footnote' => (string) __('Compared with the %1 days before that.', $periodDays),
            'customers' => $current,
            'previous_customers' => $previous,
            'trend' => $days['current'],
            'previous_trend' => $days['previous'],
        ];
    }
}
