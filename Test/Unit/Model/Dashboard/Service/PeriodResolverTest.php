<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard\Service;

use Nebula\Theme\Test\Unit\Model\Dashboard\WidgetDataServices;
use PHPUnit\Framework\TestCase;

class PeriodResolverTest extends TestCase
{
    use WidgetDataServices;

    private const NOW = '2026-07-09 13:30:00 UTC';

    public function testThePeriodIncludesTodayAndStartsAtLocalMidnight(): void
    {
        $period = $this->periodResolver(self::NOW, 'Europe/Berlin')->lastDays(30);

        $this->assertSame(30, $period->days);
        $this->assertSame('2026-06-10 00:00:00', $period->fromLocal->format('Y-m-d H:i:s'));
        $this->assertSame('2026-06-09 22:00:00', $period->fromUtc, 'CEST is UTC+2');
        $this->assertNull($period->toUtc);
    }

    public function testAnUnderOneDayPeriodIsRaisedToOne(): void
    {
        $period = $this->periodResolver(self::NOW)->lastDays(0);

        $this->assertSame(1, $period->days);
        $this->assertSame('2026-07-09 00:00:00', $period->fromLocal->format('Y-m-d H:i:s'));
    }

    public function testThePeriodSpansADstChangeWithoutLosingADay(): void
    {
        $period = $this->periodResolver('2026-03-30 08:00:00 UTC', 'Europe/Berlin')->lastDays(3);

        $this->assertSame(
            ['2026-03-28', '2026-03-29', '2026-03-30'],
            array_map(static fn (\DateTimeImmutable $day): string => $day->format('Y-m-d'), $period->localDays())
        );
        $this->assertSame('2026-03-27 23:00:00', $period->fromUtc, 'still CET (UTC+1) on 28 March');
    }

    /**
     * An order at 23:00 in New York belongs to that day, whatever the default configuration says.
     */
    public function testTheClockIsThatOfTheStoreViewsInScope(): void
    {
        $this->timezones = [1 => 'America/New_York', 2 => 'America/New_York', 3 => 'Asia/Tokyo'];
        $resolver = $this->periodResolver(self::NOW, 'Europe/Berlin');

        $this->assertSame('2026-07-09 04:00:00', $resolver->lastDays(1, 1)->fromUtc);
        $this->assertSame('2026-07-09 04:00:00', $resolver->lastDays(1, [1, 2])->fromUtc);
        $this->assertSame('2026-07-08 22:00:00', $resolver->lastDays(1, [1, 3])->fromUtc, 'mixed uses the default');
        $this->assertSame('2026-07-08 22:00:00', $resolver->lastDays(1)->fromUtc);
    }

    /**
     * Half of today against the whole of yesterday would show a drop every morning.
     */
    public function testThePreviousPeriodStopsAtTheSameTimeOfDay(): void
    {
        $resolver = $this->periodResolver(self::NOW, 'Europe/Berlin');
        $previous = $resolver->previous($resolver->lastDays(30));

        $this->assertSame(30, $previous->days);
        $this->assertSame('2026-05-11 00:00:00', $previous->fromLocal->format('Y-m-d H:i:s'));
        $this->assertSame('2026-06-09 13:30:00', $previous->toUtc);
    }

    public function testThePeriodBeforeAClosedPeriodEndsWhereThatOneBegins(): void
    {
        $resolver = $this->periodResolver(self::NOW, 'Europe/Berlin');
        $closed = $resolver->previous($resolver->lastDays(30));

        $this->assertSame($closed->fromUtc, $resolver->previous($closed)->toUtc);
    }

    public function testTheDayOfATimestampUsesTheOffsetInForceAtThatMoment(): void
    {
        $resolver = $this->periodResolver('2026-10-28 12:00:00 UTC', 'Europe/Berlin');
        $period = $resolver->lastDays(7);

        $this->assertSame(
            "DATE(DATE_ADD(o.created_at, INTERVAL CASE WHEN o.created_at < '2026-10-25 01:00:00'"
            . ' THEN 7200 ELSE 3600 END SECOND))',
            $resolver->dayExpression('o.created_at', $resolver->previous($period), $period)
        );
    }

    public function testWithoutAClockChangeTheOffsetIsFixed(): void
    {
        $resolver = $this->periodResolver(self::NOW, 'Europe/Berlin');
        $period = $resolver->lastDays(7);

        $this->assertSame(
            'DATE(DATE_ADD(o.created_at, INTERVAL 7200 SECOND))',
            $resolver->dayExpression('o.created_at', $resolver->previous($period), $period)
        );
    }
}
