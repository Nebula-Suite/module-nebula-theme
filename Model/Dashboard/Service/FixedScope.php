<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard\Service;

use Nebula\Theme\Api\V1\DashboardScopeInterface;

/**
 * A scope with given values, for a widget that a layout file pins to a period or to store views.
 */
class FixedScope implements DashboardScopeInterface
{
    /**
     * @param int $periodDays
     * @param list<int>|null $storeIds
     */
    public function __construct(
        private readonly int $periodDays,
        private readonly ?array $storeIds = null,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getPeriodDays(): int
    {
        return $this->periodDays;
    }

    /**
     * @inheritDoc
     */
    public function getStoreIds(): ?array
    {
        return $this->storeIds;
    }
}
