<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product\FormTabs;

use Nebula\Theme\Model\Product\FormTabs\PostedValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

class PostedValueTest extends TestCase
{
    /**
     * @param mixed $value
     * @param array<string, string> $posted
     */
    #[DataProvider('values')]
    public function testValuesPostAsCoresFormPostsThem(mixed $value, array $posted): void
    {
        self::assertSame($posted, (new PostedValue())->flatten($value, 'product.acme'));
    }

    /**
     * @return array<string, array{mixed, array<string, string>}>
     */
    public static function values(): array
    {
        return [
            'null posts nothing' => [null, []],
            'an empty list posts nothing' => [[], []],
            'an empty string posts' => ['', ['product.acme' => '']],
            'false' => [false, ['product.acme' => 'false']],
            'zero' => [0, ['product.acme' => '0']],
            'whole float' => [12.0, ['product.acme' => '12']],
            'fraction' => [12.5, ['product.acme' => '12.5']],
            'nested rows' => [
                ['rows' => [['a' => 1], ['a' => null, 'b' => true]]],
                ['product.acme.rows.0.a' => '1', 'product.acme.rows.1.b' => 'true'],
            ],
            'whole number keys first, ascending' => [
                ['z' => 'q', 10 => 'x', 9 => 'y'],
                ['product.acme.9' => 'y', 'product.acme.10' => 'x', 'product.acme.z' => 'q'],
            ],
        ];
    }

    public function testAKeyWithADotIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);
        (new PostedValue())->flatten(['a.b' => '1'], 'product.acme');
    }

    public function testAnObjectIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);
        (new PostedValue())->string(new \stdClass());
    }

    public function testNameNestsEveryPartAfterTheFirst(): void
    {
        self::assertSame('product[acme][rows][0]', (new PostedValue())->name('product.acme.rows.0'));
        self::assertSame('note', (new PostedValue())->name('note'));
    }
}
