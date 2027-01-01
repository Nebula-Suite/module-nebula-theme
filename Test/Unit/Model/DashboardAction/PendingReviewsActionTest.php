<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\DashboardAction;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Review\Model\ResourceModel\Review\Collection;
use Magento\Review\Model\ResourceModel\Review\CollectionFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\DashboardAction\PendingReviewsAction;

class PendingReviewsActionTest extends TestCase
{
    public function testAnInstallWithReviewDisabledGetsNoCardAndNoQuery(): void
    {
        $factory = $this->createMock(CollectionFactory::class);
        $factory->expects(self::never())->method('create');
        $url = $this->createMock(UrlInterface::class);
        $modules = $this->createMock(ModuleManager::class);
        $modules->method('isEnabled')->with('Magento_Review')->willReturn(false);

        $role = $this->roleWith(['Magento_Review::pending']);

        self::assertSame([], (new PendingReviewsAction($factory, $url, $modules, $role))->getActions());
    }

    public function testARoleWithoutAReviewsRightGetsNoCardAndNoQuery(): void
    {
        $factory = $this->createMock(CollectionFactory::class);
        $factory->expects(self::never())->method('create');
        $modules = $this->createStub(ModuleManager::class);
        $modules->method('isEnabled')->willReturn(true);
        $role = $this->roleWith(['Magento_Backend::dashboard', 'Magento_Review::ratings']);

        $action = new PendingReviewsAction($factory, $this->createStub(UrlInterface::class), $modules, $role);

        self::assertSame([], $action->getActions());
    }

    #[DataProvider('queueRights')]
    public function testAPendingQueueBecomesADashboardCard(string $right): void
    {
        $collection = $this->createMock(Collection::class);
        $collection->method('addStatusFilter')->willReturnSelf();
        $collection->method('getSize')->willReturn(2);
        $factory = $this->createMock(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);
        $url = $this->createMock(UrlInterface::class);
        $url->method('getUrl')->with('review/product/pending')->willReturn('https://admin.test/review/product/pending');
        $modules = $this->createMock(ModuleManager::class);
        $modules->method('isEnabled')->willReturn(true);

        $actions = (new PendingReviewsAction($factory, $url, $modules, $this->roleWith([$right])))->getActions();

        self::assertCount(1, $actions);
        self::assertSame(2, $actions[0]['count']);
        self::assertSame('https://admin.test/review/product/pending', $actions[0]['url']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function queueRights(): array
    {
        return [
            'pending reviews only' => ['Magento_Review::pending'],
            'all reviews only' => ['Magento_Review::reviews_all'],
        ];
    }

    /**
     * @param string[] $resources
     */
    private function roleWith(array $resources): AuthorizationInterface
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => in_array($resource, $resources, true)
        );

        return $authorization;
    }
}
