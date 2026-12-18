<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Brief;

use Nebula\Core\Api\V1\BriefScopeInterface;

/**
 * Refunds (credit memos) in the period. Core Magento has no returns, so this block
 * says refunds; a returns module can add its own block.
 */
class RefundsProvider extends AbstractProvider
{
    protected const SORT_ORDER = 50;

    /**
     * @inheritDoc
     */
    public function getId(): string
    {
        return 'refunds';
    }

    /**
     * @inheritDoc
     */
    public function getTitle(): string
    {
        return (string) __('Refunds');
    }

    /**
     * @inheritDoc
     */
    public function getAclResource(): ?string
    {
        return 'Magento_Sales::sales_creditmemo';
    }

    /**
     * @inheritDoc
     */
    public function getRows(BriefScopeInterface $scope): array
    {
        $connection = $this->connection('sales');
        $row = $connection->fetchRow(
            $connection->select()
                ->from($this->table('sales_creditmemo', 'sales'), ['n' => 'COUNT(*)'])
                ->where('store_id IN (?)', $scope->getStoreIds())
                ->where('created_at >= ?', $this->sqlTime($scope->getPeriodStart()))
                ->where('created_at < ?', $this->sqlTime($scope->getPeriodEnd()))
        ) ?: [];
        $n = (int) ($row['n'] ?? 0);
        if ($n === 0) {
            return [];
        }

        return [[
            'label' => (string) __('Refunds in the last %1 days', $scope->getPeriodDays()),
            'value' => $this->count($n),
            'status' => 'info',
            'action' => ['label' => (string) __('Open'), 'url' => $this->url->getUrl('sales/creditmemo')],
        ]];
    }
}
