<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Brief;

use Nebula\Core\Api\V1\BriefScopeInterface;

/**
 * Searches that found nothing in the period, most asked first, each with a link to
 * add a synonym.
 */
class FailedSearchProvider extends AbstractProvider
{
    protected const SORT_ORDER = 70;
    private const LIMIT = 3;

    /**
     * @inheritDoc
     */
    public function getId(): string
    {
        return 'failed_search';
    }

    /**
     * @inheritDoc
     */
    public function getTitle(): string
    {
        return (string) __('What shoppers looked for');
    }

    /**
     * @inheritDoc
     */
    public function getAclResource(): ?string
    {
        return 'Magento_Search::search';
    }

    /**
     * @inheritDoc
     */
    public function getRows(BriefScopeInterface $scope): array
    {
        $connection = $this->connection();
        $terms = $connection->fetchAll(
            $connection->select()
                ->from($this->table('search_query'), ['query_text', 'popularity'])
                ->where('num_results = 0')
                ->where('store_id IN (?)', $scope->getStoreIds())
                ->where('updated_at >= ?', $this->sqlTime($scope->getPeriodStart()))
                ->order('popularity DESC')
                ->limit(self::LIMIT)
        );

        $synonym = $this->url->getUrl('search/synonyms/new');
        return array_map(fn (array $term): array => [
            'label' => (string) __('"%1" found nothing', $term['query_text']),
            'value' => (string) __('%1 times', $this->count((int) $term['popularity'])),
            'status' => 'warn',
            'action' => ['label' => (string) __('Add a synonym'), 'url' => $synonym],
        ], $terms);
    }
}
