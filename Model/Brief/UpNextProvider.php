<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Brief;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Nebula\Core\Api\V1\BriefScopeInterface;

/**
 * What happens in the coming week: newsletters due to send and cart or catalog price
 * rules that end. Each row checks its own ACL, so the block shrinks with the role.
 */
class UpNextProvider extends AbstractProvider
{
    protected const SORT_ORDER = 90;
    private const DAYS_AHEAD = 7;
    private const LIMIT = 5;

    public function __construct(
        ResourceConnection $resource,
        UrlInterface $url,
        private readonly AuthorizationInterface $authorization,
        ?int $sortOrder = null
    ) {
        parent::__construct($resource, $url, $sortOrder);
    }

    /**
     * @inheritDoc
     */
    public function getId(): string
    {
        return 'up_next';
    }

    /**
     * @inheritDoc
     */
    public function getTitle(): string
    {
        return (string) __('Up next');
    }

    /**
     * @inheritDoc
     */
    public function getAclResource(): ?string
    {
        return null;
    }

    /**
     * @inheritDoc
     */
    public function getRows(BriefScopeInterface $scope): array
    {
        $connection = $this->connection();
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $until = $now->modify(sprintf('+%d days', self::DAYS_AHEAD));
        $rows = [];

        if ($this->authorization->isAllowed('Magento_Newsletter::queue')) {
            $queue = $connection->fetchAll(
                $connection->select()
                    ->from($this->table('newsletter_queue'), ['queue_id', 'newsletter_subject', 'queue_start_at'])
                    ->where('queue_status = 0')
                    ->where('queue_start_at >= ?', $this->sqlTime($now))
                    ->where('queue_start_at < ?', $this->sqlTime($until))
                    ->order('queue_start_at ASC')
                    ->limit(self::LIMIT)
            );
            foreach ($queue as $item) {
                $rows[] = [
                    'at' => (string) $item['queue_start_at'],
                    'label' => (string) __('Newsletter "%1" sends', $item['newsletter_subject']),
                    'value' => $this->when((string) $item['queue_start_at']),
                    'url' => $this->url->getUrl('newsletter/queue/edit', ['id' => $item['queue_id']]),
                ];
            }
        }

        $rules = [
            [
                'Magento_SalesRule::quote',
                'salesrule',
                'sales_rule/promo_quote/edit',
                static fn (string $name) => __('Cart rule "%1" ends', $name),
            ],
            [
                'Magento_CatalogRule::promo_catalog',
                'catalogrule',
                'catalog_rule/promo_catalog/edit',
                static fn (string $name) => __('Catalog rule "%1" ends', $name),
            ],
        ];
        foreach ($rules as [$acl, $table, $route, $label]) {
            if (!$this->authorization->isAllowed($acl)) {
                continue;
            }
            $ending = $connection->fetchAll(
                $connection->select()
                    ->from($this->table($table), ['rule_id', 'name', 'to_date'])
                    ->where('is_active = 1')
                    ->where('to_date >= ?', $now->format('Y-m-d'))
                    ->where('to_date < ?', $until->format('Y-m-d'))
                    ->order('to_date ASC')
                    ->limit(self::LIMIT)
            );
            foreach ($ending as $rule) {
                $rows[] = [
                    'at' => $rule['to_date'] . ' 23:59:59',
                    'label' => (string) $label((string) $rule['name']),
                    'value' => $this->when($rule['to_date'] . ' 00:00:00'),
                    'url' => $this->url->getUrl($route, ['id' => $rule['rule_id']]),
                ];
            }
        }

        usort($rows, static fn (array $a, array $b): int => strcmp($a['at'], $b['at']));

        return array_map(static function (array $row): array {
            unset($row['at']);
            return $row;
        }, array_slice($rows, 0, self::LIMIT));
    }

    /**
     * @param string $time UTC timestamp
     * @return string short day name and date
     */
    private function when(string $time): string
    {
        $stamp = strtotime($time . ' UTC');

        return $stamp === false ? '' : gmdate('D j M', $stamp);
    }
}
