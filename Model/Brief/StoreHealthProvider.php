<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Brief;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Nebula\Core\Api\V1\BriefScopeInterface;

/**
 * Indexers that need a reindex, invalidated cache types and when cron last ran.
 * Only problems get a row, except cron, which always says when it last ran.
 */
class StoreHealthProvider extends AbstractProvider
{
    protected const SORT_ORDER = 100;
    private const CRON_STALE_MINUTES = 15;

    public function __construct(
        ResourceConnection $resource,
        UrlInterface $url,
        private readonly TypeListInterface $cacheTypeList,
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
        return 'store_health';
    }

    /**
     * @inheritDoc
     */
    public function getTitle(): string
    {
        return (string) __('Store health');
    }

    /**
     * @inheritDoc
     */
    public function getAclResource(): ?string
    {
        return 'Magento_Indexer::index';
    }

    /**
     * @inheritDoc
     */
    public function getRows(BriefScopeInterface $scope): array
    {
        $connection = $this->connection();
        $rows = [];

        $invalid = (int) $connection->fetchOne(
            $connection->select()
                ->from($this->table('indexer_state'), ['n' => 'COUNT(*)'])
                ->where('status = ?', 'invalid')
        );
        if ($invalid > 0) {
            $rows[] = [
                'label' => (string) __('Indexers need a reindex'),
                'value' => $this->count($invalid),
                'status' => 'err',
                'action' => ['label' => (string) __('Open'), 'url' => $this->url->getUrl('indexer/indexer/list')],
            ];
        }

        $caches = count($this->cacheTypeList->getInvalidated());
        if ($caches > 0 && $this->authorization->isAllowed('Magento_Backend::cache')) {
            $rows[] = [
                'label' => (string) __('Cache types invalidated'),
                'value' => $this->count($caches),
                'status' => 'warn',
                'action' => ['label' => (string) __('Refresh'), 'url' => $this->url->getUrl('adminhtml/cache')],
            ];
        }

        $lastRun = (string) $connection->fetchOne(
            $connection->select()
                ->from($this->table('cron_schedule'), ['last' => 'MAX(finished_at)'])
                ->where('status = ?', 'success')
        );
        $stamp = $lastRun !== '' ? strtotime($lastRun . ' UTC') : false;
        $minutes = $stamp === false ? null : max(0, intdiv(time() - $stamp, 60));
        $rows[] = [
            'label' => (string) __('Cron'),
            'value' => match (true) {
                $minutes === null => (string) __('never ran'),
                $minutes < 120 => (string) __('ran %1 min ago', $minutes),
                default => (string) __('ran %1 h ago', intdiv($minutes, 60)),
            },
            'status' => $minutes !== null && $minutes <= self::CRON_STALE_MINUTES ? 'ok' : 'err',
        ];

        return $rows;
    }
}
