<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\DataProvider;

use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Eav\Model\Config as EavConfig;
use Nebula\Grid\Model\DataProvider\GridRequestApplier;
use Nebula\Theme\Api\V1\ProductGridFilterInterface;
use Nebula\Theme\Model\DataProvider\ProductProvider;
use Nebula\Theme\Model\OptionSource\CategoryPathOptions;
use Nebula\Theme\Model\Product\CategoryNameMap;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The product grid filter seam: a bound handler owns its field, nothing else changes.
 */
class ProductProviderFilterHandlerTest extends TestCase
{
    /** @var Collection&MockObject */
    private Collection $collection;

    protected function setUp(): void
    {
        $this->collection = $this->createMock(Collection::class);
        $this->collection->method('addAttributeToSelect')->willReturnSelf();
        $this->collection->method('joinField')->willReturnSelf();
        $this->collection->method('setStoreId')->willReturnSelf();
        $this->collection->method('getIterator')->willReturn(new \ArrayIterator([]));
        $this->collection->method('getSize')->willReturn(0);
    }

    /**
     * @param ProductGridFilterInterface[] $handlers
     */
    private function provider(array $handlers): ProductProvider
    {
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($this->collection);

        $eav = $this->createStub(EavConfig::class);
        $eav->method('getAttribute')->willReturn(false);

        return new ProductProvider(
            $factory,
            $this->createStub(Status::class),
            $this->createStub(Visibility::class),
            $this->createStub(ImageHelper::class),
            $eav,
            new GridRequestApplier(),
            $this->createStub(CategoryNameMap::class),
            $this->createStub(CategoryPathOptions::class),
            $this->createStub(LoggerInterface::class),
            $handlers
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(): array
    {
        return [
            'columns' => [
                'name' => ['filter' => 'text'],
                'stock_status' => ['filter' => 'select'],
            ],
        ];
    }

    /**
     * A recording handler that owns the given field.
     *
     * @param string $owned
     * @return ProductGridFilterInterface
     */
    private function handler(string $owned): ProductGridFilterInterface
    {
        return new class ($owned) implements ProductGridFilterInterface {
            /** @var list<array{string, mixed}> */
            public array $applied = [];

            public function __construct(private readonly string $owned)
            {
            }

            public function handlesFilter(string $field): bool
            {
                return $field === $this->owned;
            }

            public function applyFilter(Collection $collection, string $field, mixed $value): void
            {
                $this->applied[] = [$field, $value];
            }
        };
    }

    public function testAClaimedFieldGoesToTheHandlerAndSkipsTheGenericFilter(): void
    {
        $handler = $this->handler('stock_status');
        $this->collection->expects(self::never())->method('addAttributeToFilter');
        $this->collection->expects(self::never())->method('addFieldToFilter');

        $this->provider([$handler])->getData($this->definition(), ['filters' => ['stock_status' => '0']]);

        self::assertSame([['stock_status', '0']], $handler->applied);
    }

    public function testAnUnclaimedFieldStillUsesTheGenericFilter(): void
    {
        $handler = $this->handler('stock_status');
        $this->collection->expects(self::once())->method('addFieldToFilter')->with('name', ['like' => '%shirt%']);

        $this->provider([$handler])->getData($this->definition(), ['filters' => ['name' => 'shirt']]);

        self::assertSame([], $handler->applied);
    }

    public function testTheFirstHandlerToClaimAFieldWins(): void
    {
        $first = $this->handler('stock_status');
        $second = $this->handler('stock_status');

        $this->provider([$first, $second])->getData($this->definition(), ['filters' => ['stock_status' => '1']]);

        self::assertCount(1, $first->applied);
        self::assertSame([], $second->applied);
    }

    public function testAnUndeclaredFieldNeverReachesAHandler(): void
    {
        $handler = $this->handler('qty');

        $this->provider([$handler])->getData($this->definition(), ['filters' => ['qty' => '0']]);

        self::assertSame([], $handler->applied);
    }

    public function testAnEmptyValueNeverReachesAHandler(): void
    {
        $handler = $this->handler('stock_status');

        $this->provider([$handler])->getData($this->definition(), ['filters' => ['stock_status' => '']]);

        self::assertSame([], $handler->applied);
    }
}
