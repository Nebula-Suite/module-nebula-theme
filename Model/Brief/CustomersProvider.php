<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Brief;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\ResourceConnection;
use Nebula\Core\Api\V1\BriefScopeInterface;
use Nebula\Core\Model\Brief\DailySeries;

/**
 * New customer accounts, with sign ups per day as a trend, and carts left with
 * items for over an hour, both in the period.
 */
class CustomersProvider extends AbstractProvider
{
    protected const SORT_ORDER = 80;
    private const IDLE_HOURS = 1;

    public function __construct(
        ResourceConnection $resource,
        UrlInterface $url,
        private readonly DailySeries $dailySeries,
        ?int $sortOrder = null
    ) {
        parent::__construct($resource, $url, $sortOrder);
    }

    /**
     * @inheritDoc
     */
    public function getId(): string
    {
        return 'customers';
    }

    /**
     * @inheritDoc
     */
    public function getTitle(): string
    {
        return (string) __('Customers');
    }

    /**
     * @inheritDoc
     */
    public function getAclResource(): ?string
    {
        return 'Magento_Customer::manage';
    }

    /**
     * @inheritDoc
     */
    public function getRows(BriefScopeInterface $scope): array
    {
        $connection = $this->connection();
        $from = $this->sqlTime($scope->getPeriodStart());
        $to = $this->sqlTime($scope->getPeriodEnd());
        $rows = [];

        $perDay = $connection->fetchPairs(
            $connection->select()
                ->from($this->table('customer_entity'), [
                    'day' => $this->dailySeries->dayExpression('created_at', $scope),
                    'n' => 'COUNT(*)',
                ])
                ->where('store_id IN (?)', $scope->getStoreIds())
                ->where('created_at >= ?', $from)
                ->where('created_at < ?', $to)
                ->group('day')
        );
        $new = (int) array_sum($perDay);
        if ($new > 0) {
            $rows[] = [
                'label' => (string) __('New customers'),
                'value' => $this->count($new),
                'url' => $this->url->getUrl('customer/index'),
                'trend' => $this->dailySeries->fill($perDay, $scope),
            ];
        }

        $checkout = $this->connection('checkout');
        $idleBefore = gmdate('Y-m-d H:i:s', time() - self::IDLE_HOURS * 3600);
        $carts = $checkout->fetchRow(
            $checkout->select()
                ->from($this->table('quote', 'checkout'), ['n' => 'COUNT(*)'])
                ->where('is_active = 1')
                ->where('items_count > 0')
                ->where('store_id IN (?)', $scope->getStoreIds())
                ->where('updated_at >= ?', $from)
                ->where('updated_at < ?', min($to, $idleBefore))
        ) ?: [];
        $n = (int) ($carts['n'] ?? 0);
        if ($n > 0) {
            $rows[] = [
                'label' => (string) __('Abandoned carts'),
                'value' => $this->count($n),
                'status' => 'info',
                'action' => [
                    'label' => (string) __('Open carts'),
                    'url' => $this->url->getUrl('reports/report_shopcart/abandoned'),
                ],
            ];
        }

        return $rows;
    }
}
