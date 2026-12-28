<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard\Service;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

/**
 * The one definition of "last N days": N whole days in the store's timezone, today included.
 */
class PeriodResolver
{
    public function __construct(private readonly TimezoneInterface $timezone)
    {
    }

    /**
     * The last $days store-local days, today included.
     *
     * @param int $days
     * @return Period
     */
    public function lastDays(int $days): Period
    {
        $days = max(1, $days);
        $today = \DateTimeImmutable::createFromInterface($this->timezone->date())->setTime(0, 0, 0);

        return $this->period($days, $today->modify('-' . ($days - 1) . ' days'), null);
    }

    /**
     * The period of the same length that ends where $period starts.
     *
     * @param Period $period
     * @return Period
     */
    public function previous(Period $period): Period
    {
        return $this->period(
            $period->days,
            $period->fromLocal->modify('-' . $period->days . ' days'),
            $period->fromUtc
        );
    }

    /**
     * The store-local day a UTC timestamp falls on, as `Y-m-d`, or null when it does not parse.
     *
     * @param string $utc
     * @return string|null
     */
    public function localDay(string $utc): ?string
    {
        if ($utc === '') {
            return null;
        }

        try {
            return $this->timezone->date(new \DateTime($utc, new \DateTimeZone('UTC')))->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param int $days
     * @param \DateTimeImmutable $fromLocal
     * @param string|null $toUtc
     * @return Period
     */
    private function period(int $days, \DateTimeImmutable $fromLocal, ?string $toUtc): Period
    {
        return new Period(
            $days,
            $fromLocal,
            (string) $this->timezone->convertConfigTimeToUtc($fromLocal->format('Y-m-d H:i:s')),
            $toUtc
        );
    }
}
