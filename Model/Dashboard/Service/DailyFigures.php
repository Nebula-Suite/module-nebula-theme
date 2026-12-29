<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard\Service;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;

/**
 * Runs one aggregate query, grouped by store-local day, over a period and the period before it, and
 * fills the days without rows. Without them a chart would draw a line straight across a quiet day.
 */
class DailyFigures
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly PeriodResolver $periodResolver,
    ) {
    }

    /**
     * @param Select $select Aggregates only. The day column, date bounds and grouping are added here.
     * @param string $column Qualified UTC timestamp column, such as `o.created_at`.
     * @param Period $period
     * @param array<string, int|float> $empty Aggregate names with the value of a day without rows,
     *     which also decides between int and float.
     * @return array{current: list<array<string, mixed>>, previous: list<array<string, mixed>>}
     */
    public function fetch(Select $select, string $column, Period $period, array $empty): array
    {
        $previous = $this->periodResolver->previous($period);

        $select->columns(['day' => new \Zend_Db_Expr(
            $this->periodResolver->dayExpression($column, $previous, $period)
        )]);
        $select->where($column . ' >= ?', $previous->fromUtc);
        // Drops the part of the day that the previous period leaves out.
        $connection = $this->resourceConnection->getConnection();
        $select->where(
            $connection->quoteInto($column . ' < ?', (string) $previous->toUtc)
            . $connection->quoteInto(' OR ' . $column . ' >= ?', $period->fromUtc)
        );
        $select->group('day');

        $byDay = array_column($connection->fetchAll($select), null, 'day');

        return [
            'current' => $this->fill($period, $byDay, $empty),
            'previous' => $this->fill($previous, $byDay, $empty),
        ];
    }

    /**
     * @param Period $period
     * @param array<string, array<string, mixed>> $byDay
     * @param array<string, int|float> $empty
     * @return list<array<string, mixed>>
     */
    private function fill(Period $period, array $byDay, array $empty): array
    {
        $rows = [];
        foreach ($period->localDays() as $day) {
            $date = $day->format('Y-m-d');
            $row = ['date' => $date, 'label' => $day->format('M j')];
            foreach ($empty as $name => $value) {
                $found = $byDay[$date][$name] ?? $value;
                $row[$name] = is_int($value) ? (int) $found : (float) $found;
            }
            $rows[] = $row;
        }

        return $rows;
    }
}
