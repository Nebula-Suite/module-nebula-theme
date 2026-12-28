<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Nebula\Theme\Model\Dashboard\Service\MoneyFormatter;
use Nebula\Theme\Model\Dashboard\Service\OrderStatePolicy;
use Nebula\Theme\Model\Dashboard\Service\PeriodResolver;
use Nebula\Theme\Model\Dashboard\Service\StoreScope;

/**
 * Real shared services for provider tests, so each test exercises the rule it relies on rather
 * than a stub of it.
 */
trait WidgetDataServices
{
    private function storeScope(): StoreScope
    {
        return new StoreScope();
    }

    private function orderStatePolicy(): OrderStatePolicy
    {
        return new OrderStatePolicy();
    }

    /**
     * @param TimezoneInterface|null $timezone Defaults to a store in UTC, at the real current time.
     * @return PeriodResolver
     */
    private function periodResolver(?TimezoneInterface $timezone = null): PeriodResolver
    {
        if ($timezone === null) {
            $timezone = $this->createStub(TimezoneInterface::class);
            $timezone->method('date')->willReturnCallback(
                static fn (mixed $date = null): \DateTime => $date instanceof \DateTime
                    ? clone $date
                    : new \DateTime('now', new \DateTimeZone('UTC'))
            );
            $timezone->method('convertConfigTimeToUtc')->willReturnArgument(0);
        }

        return new PeriodResolver($timezone);
    }

    /**
     * @param string|null $currency What the base currency setting holds.
     * @return MoneyFormatter
     */
    private function moneyFormatter(?string $currency = 'USD'): MoneyFormatter
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($currency);

        $priceCurrency = $this->createStub(PriceCurrencyInterface::class);
        $priceCurrency->method('format')->willReturnCallback(
            static fn (float $amount, bool $container, int $precision, mixed $scope, string $code): string
                => $code . ' ' . number_format($amount, $precision)
        );

        return new MoneyFormatter($scopeConfig, $priceCurrency, $this->storeScope());
    }
}
