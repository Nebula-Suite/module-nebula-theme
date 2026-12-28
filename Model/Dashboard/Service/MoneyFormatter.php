<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard\Service;

use Magento\Directory\Model\Currency;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Base currency amounts, which is what every `base_*` order column holds.
 */
class MoneyFormatter
{
    private const FALLBACK_CURRENCY = 'USD';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly StoreScope $storeScope,
    ) {
    }

    /**
     * The base currency code for a store view, or for the default store when unscoped.
     *
     * @param int|string $storeId A store view id, or '' for every store view.
     * @return string
     */
    public function currencyCode(int|string $storeId = ''): string
    {
        $code = (string) $this->scopeConfig->getValue(
            Currency::XML_PATH_CURRENCY_BASE,
            ScopeInterface::SCOPE_STORE,
            $this->storeScope->storeId($storeId)
        );

        return $code !== '' ? $code : self::FALLBACK_CURRENCY;
    }

    /**
     * A base amount as display text with its currency symbol, for widgets that render strings.
     *
     * @param float $amount
     * @param int|string $storeId
     * @return string
     */
    public function format(float $amount, int|string $storeId = ''): string
    {
        return (string) $this->priceCurrency->format($amount, false, 2, null, $this->currencyCode($storeId));
    }
}
