<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ScopeResolverInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Stdlib\DateTime;
use Magento\Framework\Stdlib\DateTime\Intl\DateFormatterFactory;
use Magento\Framework\Stdlib\DateTime\Timezone;
use Nebula\Theme\ViewModel\HeaderDate;
use PHPUnit\Framework\TestCase;

/**
 * The date pill in the admin header.
 *
 * It printed PHP's date(), which is the server clock in the server's zone, so for the hours
 * around midnight it named a different day than the dashboard widgets, which use the store zone.
 */
class HeaderDateTest extends TestCase
{
    private const AMSTERDAM = 'Europe/Amsterdam';

    private function headerDate(string $locale, string $timezone = self::AMSTERDAM): HeaderDate
    {
        $localeResolver = $this->createStub(ResolverInterface::class);
        $localeResolver->method('getLocale')->willReturn($locale);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($timezone);

        $timezoneService = new Timezone(
            $this->createStub(ScopeResolverInterface::class),
            $localeResolver,
            new DateTime(),
            $scopeConfig,
            'default',
            'general/locale/timezone',
            new DateFormatterFactory()
        );

        return new HeaderDate($timezoneService, $localeResolver);
    }

    /**
     * 23:34 UTC on the 14th is already 01:34 on the 15th in Amsterdam (CEST).
     */
    public function testJustAfterLocalMidnightNamesTheLocalDay(): void
    {
        $at = new \DateTimeImmutable('2026-10-14 23:34:58', new \DateTimeZone('UTC'));

        self::assertSame('Thursday', $this->headerDate('en_US')->day($at));
        self::assertSame('October 15, 2026', $this->headerDate('en_US')->date($at));
    }

    /**
     * 21:30 UTC is 23:30 on the 14th in Amsterdam, so the pill must not run ahead of the store.
     */
    public function testJustBeforeLocalMidnightKeepsTheLocalDay(): void
    {
        $at = new \DateTimeImmutable('2026-10-14 21:30:00', new \DateTimeZone('UTC'));

        self::assertSame('Wednesday', $this->headerDate('en_US')->day($at));
        self::assertSame('October 14, 2026', $this->headerDate('en_US')->date($at));
    }

    public function testTheConfiguredZoneDecidesNotTheInstantsOwnZone(): void
    {
        $at = new \DateTimeImmutable('2026-10-14 23:34:58', new \DateTimeZone('UTC'));

        self::assertSame('Wednesday', $this->headerDate('en_US', 'America/New_York')->day($at));
    }

    public function testTheInterfaceLocaleDecidesTheLanguage(): void
    {
        $at = new \DateTimeImmutable('2026-10-14 23:34:58', new \DateTimeZone('UTC'));
        $headerDate = $this->headerDate('nl_NL');

        self::assertSame('donderdag', $headerDate->day($at));
        self::assertSame('15 oktober 2026', $headerDate->date($at));
    }
}
