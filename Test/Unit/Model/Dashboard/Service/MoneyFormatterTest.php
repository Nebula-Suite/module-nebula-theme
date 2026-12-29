<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard\Service;

use Nebula\Theme\Test\Unit\Model\Dashboard\WidgetDataServices;
use PHPUnit\Framework\TestCase;

class MoneyFormatterTest extends TestCase
{
    use WidgetDataServices;

    protected function setUp(): void
    {
        $this->currencies = [1 => 'EUR', 2 => 'EUR', 3 => 'PLN'];
    }

    public function testStoreViewsWithOneBaseCurrencyKeepItUnconverted(): void
    {
        $formatter = $this->moneyFormatter('EUR');

        $this->assertSame('PLN', $formatter->currencyCode(3));
        $this->assertSame('o.x', $formatter->amountExpression('o.x', 'o', 3));
        $this->assertSame('EUR', $formatter->currencyCode([1, 2]));
        $this->assertSame('o.x', $formatter->amountExpression('o.x', 'o', [1, 2]));
    }

    public function testMixedOrAllStoreViewsAreConvertedToTheMainCurrency(): void
    {
        $formatter = $this->moneyFormatter('USD');

        foreach ([null, [1, 3]] as $scope) {
            $this->assertSame('USD', $formatter->currencyCode($scope));
            $this->assertStringStartsWith(
                '(o.x) * IF(COALESCE(o.base_to_global_rate, 0) > 0, o.base_to_global_rate,',
                $formatter->amountExpression('o.x', 'o', $scope)
            );
        }
    }

    public function testAnOrderWithoutARateIsComparedWithTheMainCurrencyItself(): void
    {
        $expression = $this->moneyFormatter('EUR')->amountExpression('o.x', 'o', null);

        $this->assertStringEndsWith("IF(COALESCE(o.base_currency_code, 'EUR') = 'EUR', 1, 0))", $expression);
        $this->assertStringNotContainsString('global_currency_code', $expression);
    }

    public function testAnEmptyBaseCurrencyFallsBackToUsd(): void
    {
        $this->assertSame('USD', $this->moneyFormatter('')->currencyCode());
        $this->assertSame('USD', $this->moneyFormatter(null)->currencyCode());
    }

    public function testAmountsAreFormattedInTheCurrencyOfTheScope(): void
    {
        $this->assertSame('PLN 1,234.50', $this->moneyFormatter('EUR')->format(1234.5, 3));
        $this->assertSame('EUR 1,234.50', $this->moneyFormatter('EUR')->format(1234.5));
    }
}
