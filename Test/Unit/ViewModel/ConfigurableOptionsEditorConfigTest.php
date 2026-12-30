<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\Collection as AttributeCollection;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable\Product\Collection as ChildCollection;
use Magento\Eav\Model\Entity\Attribute\Source\SourceInterface;
use Magento\Framework\DataObject;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Theme\ViewModel\ConfigurableOptions;
use Nebula\Theme\Model\Product\SuperAttributeStoreLabels;
use Nebula\Theme\ViewModel\ProductThumbnailResolver;
use PHPUnit\Framework\TestCase;

/**
 * What the variations editor is handed. The attribute list is no longer limited to the product's
 * set, the selection comes back in stored position order, and a child's status is Magento's own
 * value, so a disabled child (2) is not read as enabled.
 */
class ConfigurableOptionsEditorConfigTest extends TestCase
{
    private ?SuperAttributeStoreLabels $storeLabels = null;

    public function testAttributesOutsideTheSetAreOfferedAndFlagged(): void
    {
        $color = $this->attribute('93', 'color', 'Color');
        $material = $this->attribute('200', 'material', 'Material');

        $viewModel = $this->viewModel([$color], [$color, $material]);

        $available = $viewModel->getAvailableAttributes(9);

        self::assertSame(['color', 'material'], array_column($available, 'code'));
        self::assertSame([true, false], array_column($available, 'inSet'));
    }

    public function testSelectionIsReturnedInStoredPositionOrderWithItsValues(): void
    {
        $type = $this->createStub(Configurable::class);
        $type->method('getConfigurableAttributesAsArray')->willReturn([
            144 => ['attribute_id' => 144, 'attribute_code' => 'size', 'label' => 'Size', 'position' => 1,
                'values' => [['value_index' => '167'], ['value_index' => '168']]],
            93 => ['attribute_id' => 93, 'attribute_code' => 'color', 'label' => 'Colour', 'position' => 0,
                'values' => [['value_index' => '49']]],
        ]);

        $selected = $this->viewModel([], [], $type)->getSelectedAttributes($this->createStub(Product::class));

        self::assertSame(['93', '144'], array_column($selected, 'id'));
        self::assertSame('Colour', $selected[0]['label']);
        self::assertSame(['167', '168'], $selected[1]['values']);
    }

    public function testAStoreViewReadsItsOwnLabelAndFollowsTheDefaultWithoutOne(): void
    {
        $type = $this->createStub(Configurable::class);
        $type->method('getConfigurableAttributesAsArray')->willReturn([
            93 => ['attribute_id' => 93, 'attribute_code' => 'color', 'label' => 'Color', 'position' => 0,
                'use_default' => '0', 'values' => []],
            144 => ['attribute_id' => 144, 'attribute_code' => 'size', 'label' => 'Size', 'position' => 1,
                'use_default' => '0', 'values' => []],
        ]);
        $this->storeLabels = $this->createStub(SuperAttributeStoreLabels::class);
        $this->storeLabels->method('forProduct')->willReturn([
            93 => ['default' => 'Color', 'store' => 'Farbe'],
            144 => ['default' => 'Size', 'store' => null],
        ]);
        $product = $this->createStub(Product::class);
        $product->method('getStoreId')->willReturn(1);

        $selected = $this->viewModel([], [], $type)->getSelectedAttributes($product);

        self::assertSame(['Farbe', 'Color', false], [$selected[0]['label'], $selected[0]['defaultLabel'], $selected[0]['useDefault']]);
        self::assertSame(['Size', true], [$selected[1]['label'], $selected[1]['useDefault']], 'Core reports use_default 0 here; the table says otherwise.');
    }

    public function testChildrenCarryTheirStatusQtyAndSelectedValues(): void
    {
        $data = [
            'id' => 102, 'sku' => 'MH01-S-Gray', 'name' => 'Hoodie S Gray', 'price' => '52.345600',
            'qty' => '17.0000', 'weight' => '1.000000', 'status' => 2, 'color' => 52, 'size' => 167,
        ];
        $child = $this->createStub(Product::class);
        $child->method('getId')->willReturn($data['id']);
        $child->method('getSku')->willReturn($data['sku']);
        $child->method('getName')->willReturn($data['name']);
        $child->method('getStatus')->willReturn($data['status']);
        $child->method('getData')->willReturnCallback(static fn (string $key = '') => $data[$key] ?? null);
        $children = $this->createStub(ChildCollection::class);
        $children->method('addAttributeToSelect')->willReturnSelf();
        $children->method('joinField')->willReturnSelf();
        $children->method('getIterator')->willReturn(new \ArrayIterator([$child]));

        $type = $this->createStub(Configurable::class);
        $type->method('getUsedProductCollection')->willReturn($children);

        $rows = $this->viewModel([], [], $type)->getChildren(
            $this->createStub(Product::class),
            [['id' => '93', 'code' => 'color'], ['id' => '144', 'code' => 'size']]
        );

        self::assertSame(102, $rows[0]['id']);
        self::assertSame(2, $rows[0]['status']);
        self::assertSame('52.3456', $rows[0]['price']);
        self::assertSame('17', $rows[0]['qty']);
        self::assertSame('1', $rows[0]['weight']);
        self::assertSame(['93' => '52', '144' => '167'], $rows[0]['values']);
    }

    /**
     * @param list<DataObject> $inSet
     * @param list<DataObject> $eligible
     * @param Configurable|null $type
     * @return ConfigurableOptions
     */
    private function viewModel(array $inSet, array $eligible, ?Configurable $type = null): ConfigurableOptions
    {
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturnOnConsecutiveCalls(
            $this->collection($inSet),
            $this->collection($eligible)
        );

        return new ConfigurableOptions(
            $type ?? $this->createStub(Configurable::class),
            $factory,
            $this->createStub(ProductThumbnailResolver::class),
            $this->storeLabels ?? $this->createStub(SuperAttributeStoreLabels::class),
            $this->createStub(FieldAclGuard::class)
        );
    }

    /**
     * @param list<DataObject> $items
     * @return AttributeCollection
     */
    private function collection(array $items): AttributeCollection
    {
        $collection = $this->createStub(AttributeCollection::class);
        $collection->method('setAttributeSetFilter')->willReturnSelf();
        $collection->method('addFieldToFilter')->willReturnSelf();
        $collection->method('setOrder')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator($items));

        return $collection;
    }

    private function attribute(string $id, string $code, string $label): DataObject
    {
        $source = $this->createStub(SourceInterface::class);
        $source->method('getAllOptions')->willReturn([['value' => '1', 'label' => 'One']]);

        return new DataObject(['id' => $id, 'attribute_code' => $code, 'frontend_label' => $label, 'source' => $source]);
    }
}
