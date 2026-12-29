<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard\Service;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * The one definition of "last N days": N days on the store's clock, today included.
 *
 * The clock is that of the store views in scope when they share a timezone, and the default
 * configuration's otherwise.
 */
class PeriodResolver
{
    public function __construct(
        private readonly TimezoneInterface $timezone,
        private readonly StoreScope $storeScope,
    ) {
    }

    /**
     * The last $days store-local days, today included.
     *
     * @param int $days
     * @param int|string|array<int|string>|null $storeIds
     * @return Period
     */
    public function lastDays(int $days, int|string|array|null $storeIds = null): Period
    {
        $days = max(1, $days);
        $now = \DateTimeImmutable::createFromInterface($this->timezone->date())->setTimezone($this->zone($storeIds));
        $from = $now->setTime(0, 0)->modify('-' . ($days - 1) . ' days');

        return new Period($days, $from, $this->utc($from), null, $now);
    }

    /**
     * The period of the same length before $period.
     *
     * For a period up to now it stops at the same time of day, so that a running day is compared
     * with the same part of a day.
     *
     * @param Period $period
     * @return Period
     */
    public function previous(Period $period): Period
    {
        $shift = '-' . $period->days . ' days';
        $from = $period->fromLocal->modify($shift);
        $to = $period->nowLocal !== null ? $this->utc($period->nowLocal->modify($shift)) : $period->fromUtc;

        return new Period($period->days, $from, $this->utc($from), $to);
    }

    /**
     * SQL for the store-local day of a UTC timestamp column, as `Y-m-d`.
     *
     * Offsets are written out because `CONVERT_TZ` needs timezone tables many servers lack.
     *
     * @param string $column Qualified column, such as `o.created_at`.
     * @param Period $first The period the query starts with.
     * @param Period $last The period the query ends with.
     * @return string
     */
    public function dayExpression(string $column, Period $first, Period $last): string
    {
        $start = $first->fromLocal;
        $end = $last->fromLocal->modify('+' . $last->days . ' days');
        $transitions = $start->getTimezone()->getTransitions($start->getTimestamp(), $end->getTimestamp()) ?: [];

        $offset = $start->getOffset();
        $cases = '';
        foreach (array_slice($transitions, 1) as $transition) {
            $cases .= sprintf(" WHEN %s < '%s' THEN %d", $column, gmdate('Y-m-d H:i:s', $transition['ts']), $offset);
            $offset = $transition['offset'];
        }
        $seconds = $cases === '' ? (string) $offset : sprintf('CASE%s ELSE %d END', $cases, $offset);

        return sprintf('DATE(DATE_ADD(%s, INTERVAL %s SECOND))', $column, $seconds);
    }

    /**
     * @param int|string|array<int|string>|null $storeIds
     * @return \DateTimeZone
     */
    private function zone(int|string|array|null $storeIds): \DateTimeZone
    {
        $names = [];
        foreach ($this->storeScope->storeIds($storeIds) ?? [] as $id) {
            $names[$this->timezone->getConfigTimezone(ScopeInterface::SCOPE_STORE, (string) $id)] = true;
        }

        return new \DateTimeZone(
            count($names) === 1 ? (string) array_key_first($names) : $this->timezone->getConfigTimezone()
        );
    }

    /**
     * @param \DateTimeImmutable $local
     * @return string `Y-m-d H:i:s` UTC
     */
    private function utc(\DateTimeImmutable $local): string
    {
        return $local->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
