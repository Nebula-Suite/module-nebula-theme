<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Brief;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Nebula\Core\Api\V1\BriefBlockProviderInterface;

/**
 * Shared plumbing for the core Morning Brief blocks: a database connection, admin
 * URLs and the sort order, which di.xml may override per block.
 */
abstract class AbstractProvider implements BriefBlockProviderInterface
{
    protected const SORT_ORDER = 100;

    public function __construct(
        protected readonly ResourceConnection $resource,
        protected readonly UrlInterface $url,
        private readonly ?int $sortOrder = null
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getSortOrder(): int
    {
        return $this->sortOrder ?? static::SORT_ORDER;
    }

    /**
     * @param string $connectionName
     * @return AdapterInterface
     */
    protected function connection(string $connectionName = ResourceConnection::DEFAULT_CONNECTION): AdapterInterface
    {
        return $this->resource->getConnection($connectionName);
    }

    /**
     * @param string $table
     * @param string $connectionName
     * @return string
     */
    protected function table(string $table, string $connectionName = ResourceConnection::DEFAULT_CONNECTION): string
    {
        return $this->resource->getTableName($table, $connectionName);
    }

    /**
     * @param \DateTimeImmutable $time
     * @return string database timestamp, UTC
     */
    protected function sqlTime(\DateTimeImmutable $time): string
    {
        return $time->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * @param int|float $number
     * @return string
     */
    protected function count(int|float $number): string
    {
        return number_format((float) $number, 0, '.', ',');
    }
}
