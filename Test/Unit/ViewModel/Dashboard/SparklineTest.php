<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel\Dashboard;

use Nebula\Theme\ViewModel\Dashboard\Sparkline;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SparklineTest extends TestCase
{
    /**
     * @return array<string, array{list<float|null>, string}>
     */
    public static function rows(): array
    {
        return [
            'from zero to the peak' => [[0.0, 5.0, 10.0], 'M0 22L50 12L100 2'],
            'all zero stays on the floor' => [[0.0, 0.0], 'M0 22L100 22'],
            'a gap breaks the line' => [[10.0, 10.0, null, 5.0, 5.0], 'M0 2L25 2M75 12L100 12'],
            'a lone value is a dot' => [[null, 10.0, null], 'M50 2h0'],
            'only gaps' => [[null, null], ''],
            'one value' => [[4.0], ''],
            'nothing' => [[], ''],
        ];
    }

    /**
     * @param list<float|null> $values
     */
    #[DataProvider('rows')]
    public function testThePath(array $values, string $expected): void
    {
        self::assertSame($expected, (new Sparkline())->path($values));
    }
}
