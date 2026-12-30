<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Dashboard;

use Magento\Backend\Controller\Adminhtml\Dashboard;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Nebula\Theme\ViewModel\Dashboard\KpiTiles;

/**
 * Magento gives the dashboard's chart and tab figures to every role that may open the dashboard.
 * Nebula asks for the sales right the key figure tiles ask for.
 */
class RefuseWithoutSalesRight
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly JsonFactory $jsonFactory,
    ) {
    }

    /**
     * @param Dashboard $subject
     * @param callable(): ResultInterface $proceed
     * @return ResultInterface
     */
    public function aroundExecute(Dashboard $subject, callable $proceed): ResultInterface
    {
        if ($this->authorization->isAllowed(KpiTiles::ACL_SALES)) {
            return $proceed();
        }

        // The chart controllers declare a Json return type, which the interceptor enforces.
        $refusal = $this->jsonFactory->create();

        return $refusal->setHttpResponseCode(403)->setData([]);
    }
}
