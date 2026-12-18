<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\Integration;

use Magento\Framework\Exception\LocalizedException;
use Magento\Integration\Controller\Adminhtml\Integration\Save;
use Magento\Integration\Model\Integration as IntegrationModel;

/**
 * Save & Activate on the integration form: core's save, then the access token an integration
 * never gets without activation.
 *
 * Core runs activation as a popup chain (permissions dialog, tokens dialog). The form already
 * carries the permissions, so the chain collapses to creating the token directly. An integration
 * with a callback and an identity link URL needs the third party to complete an OAuth exchange,
 * which cannot happen on a form post, so it is saved and left inactive.
 *
 * Core redirects relative to the current route, which here is this controller's and not the
 * integration screens'; the redirects are pinned to those screens instead.
 */
class SaveActivate extends Save
{
    private bool $saveFailed = false;

    /**
     * Saves through core, then activates.
     *
     * @return void
     */
    public function execute()
    {
        parent::execute();
        if ($this->saveFailed) {
            return;
        }

        try {
            $this->activate();
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Exception $e) {
            $this->_logger->critical($e);
            $this->messageManager->addErrorMessage(__('Internal error. Check exception log for details.'));
        }
    }

    /**
     * Creates the access token and marks the saved integration active.
     *
     * @return void
     */
    private function activate(): void
    {
        $request = $this->getRequest();
        $integrationId = (int) $request->getParam(self::PARAM_INTEGRATION_ID);
        $integration = $integrationId
            ? $this->_integrationService->get($integrationId)
            : $this->_integrationService->findByName((string) $request->getParam('name'));
        if (!$integration->getId()) {
            return;
        }

        if ($integration->getEndpoint() && $integration->getIdentityLinkUrl()) {
            $this->messageManager->addNoticeMessage(
                __(
                    "The integration '%1' uses OAuth token exchange and was saved but not activated.",
                    $this->escaper->escapeHtml($integration->getName())
                )
            );
            return;
        }

        if (!$this->_oauthService->createAccessToken($integration->getConsumerId(), false)) {
            $this->messageManager->addNoticeMessage(
                __(
                    "The integration '%1' was saved but not activated: it already has an access token.",
                    $this->escaper->escapeHtml($integration->getName())
                )
            );
            return;
        }
        $integration->setStatus(IntegrationModel::STATUS_ACTIVE)->save();
        $this->messageManager->addSuccessMessage(
            __("The integration '%1' has been activated.", $this->escaper->escapeHtml($integration->getName()))
        );
    }

    /**
     * Core redirects a missing or unreadable integration to the grid, the same target as success.
     *
     * @param int $integrationId
     * @return IntegrationModel|null
     */
    protected function getIntegration($integrationId)
    {
        $data = parent::getIntegration($integrationId);
        if ($data === null) {
            $this->saveFailed = true;
        }

        return $data;
    }

    protected function _redirect($path, $arguments = [])
    {
        $path = str_replace('*/*/', 'adminhtml/integration/', (string) $path);
        $this->saveFailed = $this->saveFailed || $path !== 'adminhtml/integration/';

        return parent::_redirect($path, $arguments);
    }
}
