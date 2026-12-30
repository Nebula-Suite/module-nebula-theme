<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel\Dashboard;

use Magento\Framework\DataObject;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Theme\Api\V1\DashboardScopeInterface;
use Nebula\Theme\Model\Dashboard\SalesOverviewProvider;
use Nebula\Theme\Model\Dashboard\Service\MoneyFormatter;
use Nebula\Theme\Model\Dashboard\Service\WidgetScope;

/**
 * Total sales over a period as a line, with the period before it as a second line on the same scale.
 */
class SalesChart implements ArgumentInterface
{
    /** The height and width of the drawing, which the page stretches to the size of the chart. */
    public const SIZE = 100;

    private const INTERVALS = 4;
    private const DATE_LABELS = 5;

    public function __construct(
        private readonly WidgetScope $widgetScope,
        private readonly SalesFigures $figures,
        private readonly SalesOverviewProvider $salesOverview,
        private readonly MoneyFormatter $moneyFormatter,
        private readonly Trend $trend,
    ) {
    }

    /**
     * @param DataObject $block Its `period_days` and `store_ids` win over the page's scope.
     * @return DashboardScopeInterface
     */
    public function getScope(DataObject $block): DashboardScopeInterface
    {
        return $this->widgetScope->forBlock($block);
    }

    /**
     * @param DashboardScopeInterface $scope
     * @return array{
     *     weekly: bool,
     *     description: string,
     *     path: string,
     *     previous_path: string,
     *     amounts: list<string>,
     *     dates: list<array{x: float, label: string}>,
     *     points: list<array{x: float, width: float, date: string, amount: string, previous_date: string,
     *         previous_amount: string}>
     * }|null Null when the admin may not see sales. The paths are empty when neither period has sales.
     */
    public function getChart(DashboardScopeInterface $scope): ?array
    {
        $data = $this->figures->get('sales_overview', $scope, $this->salesOverview->getData(...));
        if ($data === null) {
            return null;
        }

        $current = $this->trend->buckets($data['trend']);
        $previous = $this->trend->buckets($data['previous_trend']);
        $sales = array_map($this->sum(...), $current);
        $previousSales = array_map($this->sum(...), $previous);
        $peak = max([0.0, ...$sales, ...$previousSales]);
        $step = $this->step($peak);
        $top = $step * self::INTERVALS;
        $money = fn (float $amount): string => $this->moneyFormatter->format($amount, $scope->getStoreIds());

        return [
            'weekly' => count($current[0] ?? []) > 1,
            'description' => (string) __(
                'Total sales %1, in the period before %2.',
                $money($data['summary']['revenue']),
                $money($data['summary']['previous_revenue'])
            ),
            'path' => $peak > 0.0 ? $this->path($sales, $top) : '',
            'previous_path' => $peak > 0.0 ? $this->path($previousSales, $top) : '',
            'amounts' => array_map(
                fn (int $i): string => $this->moneyFormatter->format(
                    $i * $step,
                    $scope->getStoreIds(),
                    $step < 1.0 || fmod($step, 1.0) > 0.0 ? 2 : 0
                ),
                range(self::INTERVALS, 0)
            ),
            'dates' => $this->dates($current),
            'points' => $this->points($current, $sales, $previous, $previousSales, $money),
        ];
    }

    /**
     * @param list<array<string, mixed>> $days
     * @return float
     */
    private function sum(array $days): float
    {
        return (float) array_sum(array_column($days, 'revenue'));
    }

    /**
     * The amount between two lines of the grid: a round number that keeps the peak on the chart.
     *
     * @param float $peak
     * @return float
     */
    private function step(float $peak): float
    {
        if ($peak <= 0.0) {
            return 1.0;
        }
        $rough = $peak / self::INTERVALS;
        $unit = 10 ** floor(log10($rough));
        foreach ([1, 2, 2.5, 5] as $factor) {
            if ($factor * $unit >= $rough) {
                return (float) ($factor * $unit);
            }
        }

        return (float) (10 * $unit);
    }

    /**
     * @param list<float> $values
     * @param float $top The amount at the upper edge.
     * @return string
     */
    private function path(array $values, float $top): string
    {
        $points = [];
        foreach ($values as $i => $value) {
            $points[] = $this->x($i, count($values)) . ' '
                . round(self::SIZE - max(0.0, $value) / $top * self::SIZE, 2);
        }
        if (count($points) === 1) {
            return 'M' . $points[0] . 'h' . self::SIZE;
        }

        return 'M' . implode('L', $points);
    }

    private function x(int $index, int $count): float
    {
        return $count > 1 ? round($index / ($count - 1) * self::SIZE, 2) : 0.0;
    }

    /**
     * Dates spread over the axis, the first and the last day always among them.
     *
     * @param list<non-empty-list<array<string, mixed>>> $buckets
     * @return list<array{x: float, label: string}>
     */
    private function dates(array $buckets): array
    {
        $last = count($buckets) - 1;
        $labels = min(self::DATE_LABELS, count($buckets));
        $dates = [];
        for ($i = 0; $i < $labels; $i++) {
            $index = $labels > 1 ? (int) round($i * $last / ($labels - 1)) : 0;
            $dates[] = [
                'x' => $this->x($index, count($buckets)),
                'label' => $this->trend->shortDate((string) $buckets[$index][0]['date']),
            ];
        }

        return $dates;
    }

    /**
     * @param list<non-empty-list<array<string, mixed>>> $current
     * @param list<float> $sales
     * @param list<non-empty-list<array<string, mixed>>> $previous
     * @param list<float> $previousSales
     * @param callable(float): string $money
     * @return list<array{x: float, width: float, date: string, amount: string, previous_date: string,
     *     previous_amount: string}> `x` and `width` span the part of the chart that is nearest to the point.
     */
    private function points(
        array $current,
        array $sales,
        array $previous,
        array $previousSales,
        callable $money
    ): array {
        $count = count($current);
        $points = [];
        foreach ($current as $i => $days) {
            $from = $i === 0 ? 0.0 : ($this->x($i - 1, $count) + $this->x($i, $count)) / 2;
            $to = $i === $count - 1 ? (float) self::SIZE : ($this->x($i, $count) + $this->x($i + 1, $count)) / 2;
            $points[] = [
                'x' => round($from, 2),
                'width' => round($to - $from, 2),
                'date' => $this->trend->date((string) $days[0]['date']),
                'amount' => $money($sales[$i]),
                'previous_date' => $this->trend->date((string) $previous[$i][0]['date']),
                'previous_amount' => $money($previousSales[$i]),
            ];
        }

        return $points;
    }
}
