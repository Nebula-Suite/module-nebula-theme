<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard\Service;

use Magento\Directory\Model\Currency;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The currency of dashboard amounts, which start as the `base_*` columns of an order.
 *
 * Store views that share a base currency are shown in it. Every store view together, or store
 * views with different base currencies, are converted to the main currency (the base currency in
 * the default configuration) at the rate stored on each order, as Magento's reports do.
 */
class MoneyFormatter
{
    private const FALLBACK_CURRENCY = 'USD';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly StoreScope $storeScope,
        private readonly StoreManagerInterface $storeManager,
        private readonly ResourceConnection $resource,
    ) {
    }

    /**
     * The code of the currency that amounts in this scope are in.
     *
     * @param int|string|array<int|string>|null $storeIds
     * @return string
     */
    public function currencyCode(int|string|array|null $storeIds = null): string
    {
        $code = $this->sharedCurrency($storeIds)
            ?? (string) $this->scopeConfig->getValue(Currency::XML_PATH_CURRENCY_BASE);

        return $code !== '' ? $code : self::FALLBACK_CURRENCY;
    }

    /**
     * SQL for a base amount in the currency `currencyCode()` reports for the same scope.
     *
     * @param string $amount SQL expression for a base currency amount.
     * @param string $orderAlias The `sales_order` table alias in that select.
     * @param int|string|array<int|string>|null $storeIds
     * @return string
     */
    public function amountExpression(string $amount, string $orderAlias, int|string|array|null $storeIds): string
    {
        if ($this->sharedCurrency($storeIds) !== null) {
            return $amount;
        }

        // Imported orders often lack the rate. Without one, an order in the main currency counts in
        // full and any other order counts as zero, because its value is unknown. They can lack the
        // global currency code too, so the main currency comes from the configuration.
        return sprintf(
            '(%1$s) * IF(COALESCE(%2$s.base_to_global_rate, 0) > 0, %2$s.base_to_global_rate,'
            . ' IF(COALESCE(%2$s.base_currency_code, %3$s) = %3$s, 1, 0))',
            $amount,
            $orderAlias,
            $this->resource->getConnection()->quote($this->currencyCode($storeIds))
        );
    }

    /**
     * An amount as display text with its currency symbol, for widgets that render strings.
     *
     * @param float $amount
     * @param int|string|array<int|string>|null $storeIds
     * @param int $decimals
     * @return string
     */
    public function format(float $amount, int|string|array|null $storeIds = null, int $decimals = 2): string
    {
        return (string) $this->priceCurrency->format($amount, false, $decimals, null, $this->currencyCode($storeIds));
    }

    /**
     * The base currency the scoped store views have in common, or null when amounts need converting.
     *
     * @param int|string|array<int|string>|null $storeIds
     * @return string|null
     */
    private function sharedCurrency(int|string|array|null $storeIds): ?string
    {
        $codes = [];
        foreach ($this->storeScope->storeIds($storeIds) ?? [] as $id) {
            $codes[(string) $this->storeManager->getStore($id)->getBaseCurrencyCode()] = true;
        }

        return count($codes) === 1 ? (string) array_key_first($codes) : null;
    }
}
