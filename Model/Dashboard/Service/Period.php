<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard\Service;

/**
 * A run of store-local days, with its bounds in UTC for querying `created_at` columns.
 */
class Period
{
    /**
     * @param int $days
     * @param \DateTimeImmutable $fromLocal Store-local midnight of the first day.
     * @param string $fromUtc Inclusive lower bound, `Y-m-d H:i:s` UTC.
     * @param string|null $toUtc Exclusive upper bound, or null for up to now.
     * @param \DateTimeImmutable|null $nowLocal The moment a period up to now was resolved at.
     */
    public function __construct(
        public readonly int $days,
        public readonly \DateTimeImmutable $fromLocal,
        public readonly string $fromUtc,
        public readonly ?string $toUtc = null,
        public readonly ?\DateTimeImmutable $nowLocal = null,
    ) {
    }

    /**
     * Every day of the period as store-local midnight, oldest first.
     *
     * @return list<\DateTimeImmutable>
     */
    public function localDays(): array
    {
        $days = [];
        for ($i = 0; $i < $this->days; $i++) {
            $days[] = $this->fromLocal->modify('+' . $i . ' day');
        }

        return $days;
    }
}
