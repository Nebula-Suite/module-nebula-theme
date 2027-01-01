<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\MenuBadge;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Review\Model\ResourceModel\Review\Collection;
use Magento\Review\Model\ResourceModel\Review\CollectionFactory;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\MenuBadge\PendingReviewsBadge;

class PendingReviewsBadgeTest extends TestCase
{
    public function testAnInstallWithReviewDisabledGetsNoBadgeAndNoQuery(): void
    {
        $factory = $this->createMock(CollectionFactory::class);
        $factory->expects(self::never())->method('create');
        $modules = $this->createMock(ModuleManager::class);
        $modules->method('isEnabled')->with('Magento_Review')->willReturn(false);

        self::assertSame([], (new PendingReviewsBadge($factory, $modules, $this->authorization(true)))->getBadges());
    }

    public function testPendingReviewsBecomeABadgeWhenReviewIsEnabled(): void
    {
        $collection = $this->createMock(Collection::class);
        $collection->method('addStatusFilter')->willReturnSelf();
        $collection->method('getSize')->willReturn(3);
        $factory = $this->createMock(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);
        $modules = $this->createMock(ModuleManager::class);
        $modules->method('isEnabled')->willReturn(true);

        self::assertSame(
            ['Nebula_Menu::marketing_reviews_pending' => 3],
            (new PendingReviewsBadge($factory, $modules, $this->authorization(true)))->getBadges()
        );
    }

    public function testARoleWithoutAReviewRightGetsNoBadgeAndNoQuery(): void
    {
        $factory = $this->createMock(CollectionFactory::class);
        $factory->expects(self::never())->method('create');
        $modules = $this->createStub(ModuleManager::class);
        $modules->method('isEnabled')->willReturn(true);

        self::assertSame(
            [],
            (new PendingReviewsBadge($factory, $modules, $this->authorization(false)))->getBadges()
        );
    }

    private function authorization(bool $allowed): AuthorizationInterface
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($allowed);

        return $authorization;
    }
}
