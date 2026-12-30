<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel\Dashboard;

use Magento\Backend\Block\Dashboard\Bar;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\BlockInterface;

/**
 * The Lifetime Sales card of the dashboard. Magento shows this figure to every role that can open
 * the dashboard, Nebula only to a role with the sales right that the key figure tiles ask for.
 */
class LifetimeSales implements ArgumentInterface
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
    ) {
    }

    /**
     * Lifetime Sales is the first total of Magento's sales block. Its second, Average Order, is left
     * out because the key figure tiles show that for the selected period.
     *
     * @param BlockInterface|false $salesBlock
     * @return array{label: \Magento\Framework\Phrase|string, value: string, decimals: string}|null
     */
    public function getTotal(BlockInterface|false $salesBlock): ?array
    {
        if (!$salesBlock instanceof Bar || !$this->authorization->isAllowed(KpiTiles::ACL_SALES)) {
            return null;
        }

        return $salesBlock->getTotals()[0] ?? null;
    }
}
