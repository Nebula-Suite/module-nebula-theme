<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Brief;

use Magento\Review\Model\Review;
use Nebula\Core\Api\V1\BriefScopeInterface;

/**
 * Reviews waiting for moderation, with how many of them rate two stars or less.
 */
class ReviewsProvider extends AbstractProvider
{
    protected const SORT_ORDER = 60;

    /**
     * @inheritDoc
     */
    public function getId(): string
    {
        return 'reviews';
    }

    /**
     * @inheritDoc
     */
    public function getTitle(): string
    {
        return (string) __('Reviews');
    }

    /**
     * @inheritDoc
     */
    public function getAclResource(): ?string
    {
        return 'Magento_Review::pending';
    }

    /**
     * @inheritDoc
     */
    public function getRows(BriefScopeInterface $scope): array
    {
        $connection = $this->connection();
        $pending = $connection->select()
            ->from(['r' => $this->table('review')], [])
            ->join(['rs' => $this->table('review_store')], 'rs.review_id = r.review_id', [])
            ->where('r.status_id = ?', Review::STATUS_PENDING)
            ->where('rs.store_id IN (?)', $scope->getStoreIds());
        $n = (int) $connection->fetchOne((clone $pending)->columns(['n' => 'COUNT(DISTINCT r.review_id)']));
        if ($n === 0) {
            return [];
        }
        $low = (int) $connection->fetchOne(
            (clone $pending)
                ->join(['v' => $this->table('rating_option_vote')], 'v.review_id = r.review_id', [])
                ->where('v.value <= 2')
                ->columns(['n' => 'COUNT(DISTINCT r.review_id)'])
        );

        return [[
            'label' => (string) __('Reviews to moderate'),
            'value' => $this->count($n),
            'detail' => $low > 0 ? (string) __('%1 rate two stars or less', $low) : '',
            'status' => $low > 0 ? 'warn' : 'info',
            'action' => ['label' => (string) __('Moderate'), 'url' => $this->url->getUrl('review/product/pending')],
        ]];
    }
}
