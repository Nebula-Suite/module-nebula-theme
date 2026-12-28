<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard\Service;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Nebula\Theme\Model\Dashboard\Service\PeriodResolver;
use PHPUnit\Framework\TestCase;

class PeriodResolverTest extends TestCase
{
    public function testThePeriodIncludesTodayAndStartsAtLocalMidnight(): void
    {
        $period = $this->resolver('Europe/Berlin', '2026-07-09 15:30:00')->lastDays(30);

        $this->assertSame(30, $period->days);
        $this->assertSame('2026-06-10 00:00:00', $period->fromLocal->format('Y-m-d H:i:s'));
        $this->assertNull($period->toUtc);
    }

    public function testTheLocalStartIsConvertedToUtc(): void
    {
        $period = $this->resolver('Europe/Berlin', '2026-07-09 15:30:00')->lastDays(30);

        $this->assertSame('2026-06-09 22:00:00', $period->fromUtc, 'CEST is UTC+2');
    }

    public function testAnUnderOneDayPeriodIsRaisedToOne(): void
    {
        $period = $this->resolver('UTC', '2026-07-09 15:30:00')->lastDays(0);

        $this->assertSame(1, $period->days);
        $this->assertSame('2026-07-09 00:00:00', $period->fromLocal->format('Y-m-d H:i:s'));
    }

    public function testThePeriodSpansADstChangeWithoutLosingADay(): void
    {
        $period = $this->resolver('Europe/Berlin', '2026-03-30 10:00:00')->lastDays(3);

        $this->assertSame(
            ['2026-03-28', '2026-03-29', '2026-03-30'],
            array_map(static fn (\DateTimeImmutable $day): string => $day->format('Y-m-d'), $period->localDays())
        );
        $this->assertSame('2026-03-27 23:00:00', $period->fromUtc, 'still CET (UTC+1) on 28 March');
    }

    public function testTheLocalDayOfAUtcTimestampFollowsTheStoreTimezone(): void
    {
        $resolver = $this->resolver('Europe/Berlin', '2026-07-09 15:30:00');

        $this->assertSame('2026-07-10', $resolver->localDay('2026-07-09 22:15:00'));
        $this->assertSame('2026-07-09', $resolver->localDay('2026-07-09 21:45:00'));
    }

    public function testAnUnreadableTimestampHasNoLocalDay(): void
    {
        $resolver = $this->resolver('UTC', '2026-07-09 15:30:00');

        $this->assertNull($resolver->localDay(''));
        $this->assertNull($resolver->localDay('not a date'));
    }

    public function testThePreviousPeriodIsTheSameLengthAndEndsWhereTheCurrentOneBegins(): void
    {
        $resolver = $this->resolver('Europe/Berlin', '2026-07-09 15:30:00');
        $current = $resolver->lastDays(30);
        $previous = $resolver->previous($current);

        $this->assertSame(30, $previous->days);
        $this->assertSame('2026-05-11 00:00:00', $previous->fromLocal->format('Y-m-d H:i:s'));
        $this->assertSame($current->fromUtc, $previous->toUtc);
    }

    private function resolver(string $timezoneName, string $now): PeriodResolver
    {
        $zone = new \DateTimeZone($timezoneName);
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('date')->willReturnCallback(
            static fn (mixed $date = null): \DateTime => $date instanceof \DateTime
                ? (clone $date)->setTimezone($zone)
                : new \DateTime($now, $zone)
        );
        $timezone->method('convertConfigTimeToUtc')->willReturnCallback(
            static fn (string $date): string => (new \DateTime($date, $zone))
                ->setTimezone(new \DateTimeZone('UTC'))
                ->format('Y-m-d H:i:s')
        );

        return new PeriodResolver($timezone);
    }
}
