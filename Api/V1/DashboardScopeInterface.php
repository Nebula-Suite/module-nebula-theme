<?php

declare(strict_types=1);

namespace Nebula\Theme\Api\V1;

/**
 * The period and the store views a dashboard widget reports on.
 *
 * The default implementation reads the request. Give it another one with a `preference` in
 * `etc/adminhtml/di.xml` to take the selection from somewhere else, such as the admin session.
 */
interface DashboardScopeInterface
{
    /**
     * The number of days, today included.
     *
     * @return int
     */
    public function getPeriodDays(): int;

    /**
     * The store view ids, or null for every store view. An empty list matches nothing.
     *
     * @return list<int>|null
     */
    public function getStoreIds(): ?array;
}
