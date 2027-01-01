<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Observer;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Event\Observer;
use Nebula\Component\Model\Authorization\DefinitionAccessControl;
use Nebula\Component\Model\Event\DefinitionResolveEvent;
use Nebula\Theme\Observer\PendingReviewGridAccess;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PendingReviewGridAccessTest extends TestCase
{
    /**
     * @return array<string, array{list<string>, bool}>
     */
    public static function roles(): array
    {
        return [
            'only All Reviews' => [['Magento_Review::reviews_all'], true],
            'only Pending Reviews' => [['Magento_Review::pending'], true],
            'neither' => [[], false],
        ];
    }

    /**
     * The grid block and its data endpoint both decide with DefinitionAccessControl.
     *
     * @param list<string> $rights
     */
    #[DataProvider('roles')]
    public function testEitherReviewRightOpensThePendingGrid(array $rights, bool $allowed): void
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => in_array($resource, $rights, true)
        );
        $definition = json_decode(
            (string) file_get_contents(__DIR__ . '/../../../view/adminhtml/grid/review_product_pending.json'),
            true,
            flags: JSON_THROW_ON_ERROR
        );
        $event = new DefinitionResolveEvent('grid', 'review_product_pending', $definition);

        (new PendingReviewGridAccess($authorization))->execute(new Observer(['event' => $event]));

        $this->assertSame($allowed, (new DefinitionAccessControl($authorization))->isAllowed($event->getDefinition()));
    }

    public function testAnotherGridKeepsItsRight(): void
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(false);
        $event = new DefinitionResolveEvent('grid', 'other', ['acl' => 'Magento_Review::pending']);

        (new PendingReviewGridAccess($authorization))->execute(new Observer(['event' => $event]));

        $this->assertSame(['acl' => 'Magento_Review::pending'], $event->getDefinition());
    }
}
