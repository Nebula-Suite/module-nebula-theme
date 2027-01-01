<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Plugin\Review;

use Magento\Backend\Model\View\Result\Redirect;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Review\Controller\Adminhtml\Product\NewAction;
use Nebula\Core\Api\V1\AdminThemeStateInterface;
use Nebula\Theme\Plugin\Review\RedirectNewReviewToModal;
use PHPUnit\Framework\TestCase;

class RedirectNewReviewToModalTest extends TestCase
{
    public function testStockAdminThemeKeepsCorePage(): void
    {
        $factory = $this->createMock(RedirectFactory::class);
        $factory->expects($this->never())->method('create');
        $themeState = $this->createStub(AdminThemeStateInterface::class);
        $themeState->method('isNebulaRendering')->willReturn(false);
        $core = $this->createStub(Redirect::class);

        $result = (new RedirectNewReviewToModal($factory, $themeState))
            ->aroundExecute($this->createStub(NewAction::class), static fn () => $core);

        $this->assertSame($core, $result);
    }
}
