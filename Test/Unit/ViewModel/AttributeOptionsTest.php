<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Eav\AttributeFactory;
use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Swatches\Helper\Data as SwatchHelper;
use Magento\Swatches\Helper\Media as SwatchMedia;
use Nebula\Theme\ViewModel\AttributeOptions;
use PHPUnit\Framework\TestCase;

/**
 * What the option editor opens with, which an untouched save posts straight back.
 */
class AttributeOptionsTest extends TestCase
{
    /**
     * The source labels options for the current store. Measured on a one-view shop, that was the store view,
     * so the Admin column opened on "Klein" and an untouched save wrote it over the admin label "Small".
     */
    public function testTheAdminColumnOpensOnTheAdminLabelNotTheCurrentStores(): void
    {
        $option = $this->viewModel()->getExistingOptions(164)[0];

        self::assertSame('Small', $option['label']);
        self::assertSame([0 => 'Small', 1 => 'Klein'], $option['store_labels']);
    }

    public function testAVisualSwatchOpensOnItsStoredColourOrImage(): void
    {
        $options = $this->viewModel(visual: true, swatches: [
            ['option_id' => 217, 'store_id' => 0, 'type' => 1, 'value' => '#ff0000'],
            ['option_id' => 218, 'store_id' => 0, 'type' => 2, 'value' => '/s/t/stripes.png'],
        ])->getExistingOptions(164);

        self::assertSame(['swatch' => '#ff0000', 'swatch_url' => ''], array_intersect_key($options[0], ['swatch' => 1, 'swatch_url' => 1]));
        self::assertSame('/s/t/stripes.png', $options[1]['swatch']);
        self::assertSame('thumb:/s/t/stripes.png', $options[1]['swatch_url']);
    }

    public function testATextSwatchOpensOnItsValuePerStore(): void
    {
        $options = $this->viewModel(text: true, swatches: [
            ['option_id' => 217, 'store_id' => 0, 'type' => 0, 'value' => 'S'],
            ['option_id' => 217, 'store_id' => 1, 'type' => 0, 'value' => 'K'],
        ])->getExistingOptions(164);

        self::assertSame([0 => 'S', 1 => 'K'], $options[0]['swatch_text']);
        self::assertSame([], $options[1]['swatch_text']);
    }

    /**
     * Swatches' save plugin is what maps `optionvisual` back to `option`. With the module off, a swatch
     * attribute has to open as the dropdown it is stored as, or its option edits would be dropped.
     */
    public function testASwatchAttributeOpensAsADropdownWhileSwatchesIsDisabled(): void
    {
        $option = $this->viewModel(visual: true, swatchesEnabled: false, swatches: [
            ['option_id' => 217, 'store_id' => 0, 'type' => 1, 'value' => '#ff0000'],
        ])->getExistingOptions(164)[0];

        self::assertArrayNotHasKey('swatch', $option);
        self::assertSame('Small', $option['label']);
    }

    public function testADropdownCarriesNoSwatchFields(): void
    {
        $option = $this->viewModel()->getExistingOptions(164)[0];

        self::assertArrayNotHasKey('swatch', $option);
        self::assertArrayNotHasKey('swatch_text', $option);
    }

    /**
     * @param list<array{option_id: int, store_id: int, type: int, value: string}> $swatches
     */
    private function viewModel(
        bool $visual = false,
        bool $text = false,
        array $swatches = [],
        bool $swatchesEnabled = true
    ): AttributeOptions {
        $source = $this->createMock(AbstractSource::class);
        // Labelled for store 1, as the source did on the one-view shop.
        $source->method('getAllOptions')->willReturn([['value' => '217', 'label' => 'Klein'], ['value' => '218', 'label' => 'Large']]);

        $attribute = $this->createMock(Attribute::class);
        $attribute->method('load')->willReturnSelf();
        $attribute->method('getId')->willReturn(164);
        $attribute->method('getSource')->willReturn($source);
        $attribute->method('getDefaultValue')->willReturn('218');

        $factory = $this->createMock(AttributeFactory::class);
        $factory->method('create')->willReturn($attribute);

        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('join')->willReturnSelf();
        $lastWhere = ['', null];
        $select->method('where')->willReturnCallback(function (string $cond, $value = null) use ($select, &$lastWhere) {
            $lastWhere = [$cond, $value];
            return $select;
        });

        $labels = ['217' => [['store_id' => 0, 'value' => 'Small'], ['store_id' => 1, 'value' => 'Klein']], '218' => [['store_id' => 0, 'value' => 'Large']]];
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturn('1');
        $connection->method('fetchAll')->willReturnCallback(static function () use (&$lastWhere, $labels, $swatches) {
            [$cond, $value] = $lastWhere;
            return $cond === 'o.attribute_id = ?' ? $swatches : $labels[(string) $value];
        });

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $helper = $this->createMock(SwatchHelper::class);
        if (!$swatchesEnabled) {
            $helper->expects(self::never())->method(self::anything());
        }
        $helper->method('isVisualSwatch')->willReturn($visual);
        $helper->method('isTextSwatch')->willReturn($text);

        $media = $this->createMock(SwatchMedia::class);
        $media->method('getSwatchAttributeImage')->willReturnCallback(static fn (string $type, string $file) => 'thumb:' . $file);

        $modules = $this->createStub(ModuleManager::class);
        $modules->method('isEnabled')->willReturnCallback(
            static fn (string $name) => $name !== 'Magento_Swatches' || $swatchesEnabled
        );

        return new AttributeOptions(
            $this->createStub(StoreManagerInterface::class),
            $factory,
            $resource,
            $helper,
            $media,
            $this->createStub(UrlInterface::class),
            $modules
        );
    }
}
