<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\Catalog\Model\ResourceModel\Product\Attribute\Collection;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory
    as ProductAttributeCollectionFactory;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Eav\Model\Entity\Attribute\Source\SourceInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Theme\ViewModel\ConfigurableOptions;
use Nebula\Theme\Model\Product\SuperAttributeStoreLabels;
use Nebula\Theme\ViewModel\ProductThumbnailResolver;

/**
 * An attribute whose source model was deleted with its module leaves a row
 * behind that throws when resolved. It must cost that one attribute, not the
 * whole variation wizard.
 */
class ConfigurableOptionsSourceTest extends TestCase
{
    private ?SuperAttributeStoreLabels $storeLabels = null;

    private ConfigurableOptions $viewModel;

    /** @var ProductAttributeCollectionFactory&Stub */
    private ProductAttributeCollectionFactory $collectionFactory;

    protected function setUp(): void
    {
        $this->collectionFactory = $this->createStub(ProductAttributeCollectionFactory::class);

        $this->viewModel = new ConfigurableOptions(
            $this->createStub(Configurable::class),
            $this->collectionFactory,
            $this->createStub(ProductThumbnailResolver::class),
            $this->storeLabels ?? $this->createStub(SuperAttributeStoreLabels::class),
            $this->createStub(FieldAclGuard::class)
        );
    }

    public function testAttributeWithUnresolvableSourceModelIsSkipped(): void
    {
        $broken = $this->attribute('myparcel_age_check', 'Age check');
        $broken->sourceError = new \ReflectionException(
            'Class "MyParcelNL\\Magento\\Model\\Source\\AgeCheckOptions" does not exist'
        );

        $healthy = $this->attribute('color', 'Colour');
        $healthy->source = $this->source([['value' => '5', 'label' => 'Red']]);

        $this->givenCollectionReturns([$broken, $healthy]);

        $available = $this->viewModel->getAvailableAttributes(4);

        self::assertCount(1, $available, 'The healthy attribute must survive its broken neighbour.');
        self::assertSame('color', $available[0]['code']);
    }

    public function testAttributeWhoseOptionsThrowIsSkipped(): void
    {
        $source = $this->createStub(SourceInterface::class);
        $source->method('getAllOptions')->willThrowException(new \RuntimeException('table is gone'));

        $broken = $this->attribute('legacy_select', 'Legacy');
        $broken->source = $source;

        $this->givenCollectionReturns([$broken]);

        self::assertSame([], $this->viewModel->getAvailableAttributes(4));
    }

    public function testAttributeWithNoOptionsIsNotOffered(): void
    {
        $empty = $this->attribute('unused_select', 'Unused');
        $empty->source = $this->source([['value' => '', 'label' => ' ']]);

        $this->givenCollectionReturns([$empty]);

        self::assertSame([], $this->viewModel->getAvailableAttributes(4));
    }

    /**
     * @param list<AttributeStub> $attributes
     */
    private function givenCollectionReturns(array $attributes): void
    {
        $collection = $this->createStub(Collection::class);
        $collection->method('setAttributeSetFilter')->willReturnSelf();
        $collection->method('addFieldToFilter')->willReturnSelf();
        $collection->method('setOrder')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator($attributes));

        $this->collectionFactory->method('create')->willReturn($collection);
    }

    /**
     * `getFrontendLabel()` is a magic getter on AbstractAttribute, so it cannot be
     * mocked. The collection is iterated rather than type-checked, so a stub that
     * answers the four calls the loop makes is both sufficient and honest.
     */
    private function attribute(string $code, string $label): AttributeStub
    {
        return new AttributeStub($code, $label);
    }

    /**
     * @param list<array{value: string, label: string}> $options
     * @return SourceInterface&Stub
     */
    private function source(array $options): SourceInterface
    {
        $source = $this->createStub(SourceInterface::class);
        $source->method('getAllOptions')->willReturn($options);

        return $source;
    }
}

/**
 * Minimal stand-in for an EAV attribute row as the wizard reads it.
 */
class AttributeStub
{
    public ?SourceInterface $source = null;

    public ?\Throwable $sourceError = null;

    public function __construct(
        private readonly string $code,
        private readonly string $label
    ) {
    }

    public function getSource(): ?SourceInterface
    {
        if ($this->sourceError !== null) {
            throw $this->sourceError;
        }

        return $this->source;
    }

    public function getId(): string
    {
        return '1';
    }

    public function getAttributeCode(): string
    {
        return $this->code;
    }

    public function getFrontendLabel(): string
    {
        return $this->label;
    }
}
