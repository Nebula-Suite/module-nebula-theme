<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Dashboard;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Theme\Model\Dashboard\Service\DailyFigures;
use Nebula\Theme\Model\Dashboard\Service\MoneyFormatter;
use Nebula\Theme\Model\Dashboard\Service\OrderStatePolicy;
use Nebula\Theme\Model\Dashboard\Service\PeriodResolver;
use Nebula\Theme\Model\Dashboard\Service\StoreScope;

/**
 * Real shared services for provider tests, so each test exercises the rule it relies on rather
 * than a stub of it. Only the database, the clock and the store list are stand-ins.
 *
 * The clock is fixed at 2026-08-14 12:00:00 UTC, a Friday.
 */
trait WidgetDataServices
{
    /** @var list<string> Every query that ran, as text with its values filled in. */
    private array $queries = [];

    /** @var array<int, string> Base currency per store view. */
    private array $currencies = [1 => 'USD', 2 => 'USD', 3 => 'USD'];

    /** @var array<int, string> Timezone per store view, UTC when absent. */
    private array $timezones = [];

    /** @var list<int> */
    private array $inactiveStores = [];

    private function storeScope(): StoreScope
    {
        return new StoreScope($this->storeManager());
    }

    private function orderStatePolicy(): OrderStatePolicy
    {
        return new OrderStatePolicy();
    }

    private function storeManager(): StoreManagerInterface
    {
        $stores = [];
        foreach ($this->currencies as $id => $currency) {
            $store = $this->createStub(Store::class);
            $store->method('getId')->willReturn($id);
            $store->method('getName')->willReturn('Store ' . $id);
            $store->method('getIsActive')->willReturn(!in_array($id, $this->inactiveStores, true));
            $store->method('getBaseCurrencyCode')->willReturn($currency);
            $stores[$id] = $store;
        }

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($stores);
        $storeManager->method('getStore')->willReturnCallback(static fn (mixed $id): Store => $stores[$id]);

        return $storeManager;
    }

    /**
     * @param string $now
     * @param string $defaultZone
     * @return PeriodResolver
     */
    private function periodResolver(string $now = '2026-08-14 12:00:00 UTC', string $defaultZone = 'UTC'): PeriodResolver
    {
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('date')->willReturnCallback(static fn (): \DateTime => new \DateTime($now));
        $timezone->method('getConfigTimezone')->willReturnCallback(
            fn (mixed $scope = null, mixed $store = null): string => $store === null
                ? $defaultZone
                : ($this->timezones[(int) $store] ?? 'UTC')
        );

        return new PeriodResolver($timezone, $this->storeScope());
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

        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('quote')->willReturnCallback(static fn (string $value): string => "'" . $value . "'");
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);

        return new MoneyFormatter(
            $scopeConfig,
            $priceCurrency,
            $this->storeScope(),
            $this->storeManager(),
            $resource
        );
    }

    private function dailyFigures(ResourceConnection $resource): DailyFigures
    {
        return new DailyFigures($resource, $this->periodResolver());
    }

    /**
     * A database that records each query in $queries and answers with the next result.
     *
     * @param list<array<string, mixed>> ...$results One list of rows per query, in order.
     * @return ResourceConnection
     */
    private function database(array ...$results): ResourceConnection
    {
        $this->queries = [];
        $next = function (Select $select) use (&$results): array {
            $this->queries[] = (string) $select;

            return array_shift($results) ?? [];
        };

        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturnCallback(fn (): Select => $this->select());
        $connection->method('quoteInto')->willReturnCallback($this->fillIn(...));
        $connection->method('fetchAll')->willReturnCallback($next);
        $connection->method('fetchRow')->willReturnCallback(
            static fn (Select $select): array|false => $next($select)[0] ?? false
        );

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return $resource;
    }

    /**
     * A select that renders the clauses it was given, close enough to SQL to assert on.
     *
     * @return Select
     */
    private function select(): Select
    {
        $columns = $joins = $wheres = $groups = [];
        $select = $this->createStub(Select::class);
        $addColumns = static function (array $added) use (&$columns): void {
            foreach ($added as $alias => $expression) {
                $columns[] = $expression . ' AS ' . $alias;
            }
        };
        $select->method('from')->willReturnCallback(
            static function (array $table, array $added) use ($select, $addColumns, &$joins): Select {
                $joins[] = 'FROM ' . current($table) . ' AS ' . key($table);
                $addColumns($added);

                return $select;
            }
        );
        $select->method('columns')->willReturnCallback(
            static function (array $added) use ($select, $addColumns): Select {
                $addColumns($added);

                return $select;
            }
        );
        foreach (['joinInner' => 'JOIN', 'joinLeft' => 'LEFT JOIN'] as $method => $keyword) {
            $select->method($method)->willReturnCallback(
                static function (array $table, string $on) use ($select, $keyword, &$joins): Select {
                    $joins[] = sprintf('%s (%s) AS %s ON %s', $keyword, current($table), key($table), $on);

                    return $select;
                }
            );
        }
        $select->method('where')->willReturnCallback(
            function (string $condition, mixed $value = null) use ($select, &$wheres): Select {
                $wheres[] = '(' . $this->fillIn($condition, $value) . ')';

                return $select;
            }
        );
        $select->method('group')->willReturnCallback(
            static function (mixed $group) use ($select, &$groups): Select {
                $groups[] = (string) $group;

                return $select;
            }
        );
        foreach (['having', 'order', 'limit'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $select->method('__toString')->willReturnCallback(
            static function () use (&$columns, &$joins, &$wheres, &$groups): string {
                return 'SELECT ' . implode(', ', $columns) . ' ' . implode(' ', $joins)
                    . ' WHERE ' . implode(' AND ', $wheres) . ' GROUP BY ' . implode(', ', $groups);
            }
        );

        return $select;
    }

    private function fillIn(string $condition, mixed $value = null): string
    {
        $quote = static fn (mixed $one): string => is_int($one) ? (string) $one : "'" . $one . "'";

        return str_replace('?', implode(', ', array_map($quote, (array) $value)), $condition);
    }
}
