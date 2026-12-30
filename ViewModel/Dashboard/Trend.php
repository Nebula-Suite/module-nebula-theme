<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel\Dashboard;

use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

/**
 * Splits the days of a trend into the points of a line, and writes days and numbers in the admin's
 * language.
 */
class Trend
{
    /** Longer periods get one point per week, because their days no longer fit in a tile. */
    private const MAX_DAILY_POINTS = 90;

    public function __construct(
        private readonly ResolverInterface $localeResolver,
        private readonly TimezoneInterface $timezone,
    ) {
    }

    /**
     * The days of each point. Weeks are counted back from the last day, and the days left over at
     * the start are dropped: a short first week would look like a fall.
     *
     * @param list<array<string, mixed>> $trend
     * @return list<non-empty-list<array<string, mixed>>>
     */
    public function buckets(array $trend): array
    {
        $size = count($trend) > self::MAX_DAILY_POINTS ? 7 : 1;

        return array_chunk(array_slice($trend, count($trend) % $size), $size);
    }

    /**
     * @param int|float $value
     * @return string At most one decimal.
     */
    public function number(int|float $value): string
    {
        $formatter = new \NumberFormatter($this->localeResolver->getLocale(), \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 1);

        return (string) $formatter->format($value);
    }

    /**
     * @param string $day A store-local day as `Y-m-d`.
     * @return string
     */
    public function date(string $day): string
    {
        return $this->timezone->formatDateTime(
            new \DateTimeImmutable($day, new \DateTimeZone('UTC')),
            \IntlDateFormatter::MEDIUM,
            \IntlDateFormatter::NONE,
            $this->localeResolver->getLocale(),
            'UTC'
        );
    }

    /**
     * Day and month without the year, for the labels of an axis.
     *
     * @param string $day A store-local day as `Y-m-d`.
     * @return string
     */
    public function shortDate(string $day): string
    {
        $locale = $this->localeResolver->getLocale();
        $formatter = new \IntlDateFormatter(
            $locale,
            \IntlDateFormatter::NONE,
            \IntlDateFormatter::NONE,
            'UTC',
            null,
            (string) (new \IntlDatePatternGenerator($locale))->getBestPattern('MMMd')
        );

        return (string) $formatter->format(new \DateTimeImmutable($day, new \DateTimeZone('UTC')));
    }
}
