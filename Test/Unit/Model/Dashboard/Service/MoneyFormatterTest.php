<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard\Service;

use Nebula\Theme\Test\Unit\Model\Dashboard\WidgetDataServices;
use PHPUnit\Framework\TestCase;

class MoneyFormatterTest extends TestCase
{
    use WidgetDataServices;

    public function testTheConfiguredBaseCurrencyIsUsed(): void
    {
        $this->assertSame('EUR', $this->moneyFormatter('EUR')->currencyCode(2));
    }

    public function testAnEmptyBaseCurrencyFallsBackToUsd(): void
    {
        $this->assertSame('USD', $this->moneyFormatter('')->currencyCode());
        $this->assertSame('USD', $this->moneyFormatter(null)->currencyCode());
    }

    public function testAmountsAreFormattedInTheStoreCurrency(): void
    {
        $this->assertSame('EUR 1,234.50', $this->moneyFormatter('EUR')->format(1234.5, 2));
    }
}
