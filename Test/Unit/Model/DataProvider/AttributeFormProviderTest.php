<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\DataProvider;

use Magento\Catalog\Model\Product\Attribute\Frontend\Inputtype\Presentation;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Eav\AttributeFactory;
use Magento\Eav\Model\Entity\Attribute as EavAttribute;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\DataProvider\AttributeFormProvider;

/**
 * The shape of `frontend_label`, and only that, because the shape is what broke.
 *
 * The attribute edit form declares its label field as `frontend_label[0]` — the name Magento's save
 * controller reads, where the index is a store id and 0 is the admin default. `Form::getFieldValue()`
 * resolves a bracketed key by walking the path, so it needs `frontend_label` to BE an array. The
 * attribute carries it as a plain string, the walk hit a scalar at the first segment and gave up, and
 * the field rendered empty.
 *
 * That was not cosmetic. The field is `required`, so an empty value failed validation and no product
 * attribute could be saved from the screen at all — the failure was in the primary action, while the
 * symptom was one blank input next to a panel showing the same label filled in.
 */
class AttributeFormProviderTest extends TestCase
{
    public function testTheDefaultLabelIsIndexedAtZeroWhereTheFieldNameLooksForIt(): void
    {
        $data = $this->provider()->getData([], ['entityId' => 7]);

        $this->assertIsArray($data['frontend_label'], 'A bracketed field name needs an array to walk into.');
        $this->assertSame('Recommended dimmer', $data['frontend_label'][0]);
    }

    public function testStoreLabelsKeepTheirOwnStoreIdsAlongsideTheDefault(): void
    {
        $data = $this->provider()->getData([], ['entityId' => 7]);

        $this->assertSame(
            [0 => 'Recommended dimmer', 3 => 'Aanbevolen dimmer'],
            $data['frontend_label'],
            'frontend_label[<storeId>] is the form field name, so the index has to be the store id.'
        );
    }

    /**
     * The scalar stays reachable too. `store_labels` is what the Manage Labels snippet reads for the
     * per-store rows, and nothing about indexing the default should disturb it.
     */
    public function testStoreLabelsSurviveUntouched(): void
    {
        $data = $this->provider()->getData([], ['entityId' => 7]);

        $this->assertSame([3 => 'Aanbevolen dimmer'], $data['store_labels']);
    }

    /**
     * Core's Save reads `default_value` from one param per input type and writes it even when absent, so
     * each type's field has to open on the stored default or a save wipes it.
     */
    public function testTheStoredDefaultOpensInTheFieldCoreReadsForTheType(): void
    {
        self::assertSame('10', $this->provider(input: 'text', default: '10')->getData([], ['entityId' => 7])['default_value_text']);
        self::assertSame('1', $this->provider(input: 'boolean', default: '1')->getData([], ['entityId' => 7])['default_value_yesno']);
        self::assertSame('Long', $this->provider(input: 'textarea', default: 'Long')->getData([], ['entityId' => 7])['default_value_textarea']);
    }

    public function testASelectKeepsItsDefaultOnTheOptionsNotInAField(): void
    {
        $data = $this->provider(input: 'select', default: '5')->getData([], ['entityId' => 7]);

        self::assertSame([], array_filter(array_keys($data), static fn ($key) => str_starts_with((string) $key, 'default_value_')));
    }

    /**
     * Core stores a datetime default in UTC and parses the posted one in the store timezone, so it opens
     * in the store timezone or every save shifts it by the offset.
     */
    public function testADatetimeDefaultOpensInTheStoreTimezone(): void
    {
        $data = $this->provider(input: 'datetime', default: '2026-09-26 10:00:00')->getData([], ['entityId' => 7]);

        self::assertSame('2026-09-26 12:00:00', $data['default_value_datetime']);
    }

    public function testAnAttributeThatDoesNotLoadYieldsNothing(): void
    {
        $this->assertSame([], $this->provider(attributeId: 0)->getData([], ['entityId' => 7]));
    }

    public function testNoEntityIdYieldsNothing(): void
    {
        $this->assertSame([], $this->provider()->getData([], []));
    }

    /**
     * Core stores a swatch attribute as `select` and keeps the swatch type in `additional_data`. Its form offers
     * `swatch_visual` / `swatch_text`, and the options editor and the swatch settings both key on those.
     */
    public function testASwatchAttributeOpensAsItsSwatchTypeWithItsSettings(): void
    {
        $visual = '{"swatch_input_type":"visual","update_product_preview_image":1,"use_product_image_for_swatch":0}';
        $data = $this->provider(input: 'select', additionalData: $visual)->getData([], ['entityId' => 7]);

        self::assertSame('swatch_visual', $data['frontend_input']);
        self::assertSame('1', $data['update_product_preview_image']);
        self::assertSame('0', $data['use_product_image_for_swatch']);

        $text = $this->provider(input: 'select', additionalData: '{"swatch_input_type":"text"}')->getData([], ['entityId' => 7]);
        self::assertSame('swatch_text', $text['frontend_input']);
        self::assertArrayNotHasKey('update_product_preview_image', $text);
    }

    /** With Swatches off nothing maps the swatch post names back to `option`, so it edits as a dropdown. */
    public function testASwatchAttributeOpensAsADropdownWhileSwatchesIsDisabled(): void
    {
        $visual = '{"swatch_input_type":"visual","update_product_preview_image":1}';
        $data = $this->provider(input: 'select', additionalData: $visual, swatchesEnabled: false)->getData([], ['entityId' => 7]);

        self::assertSame('select', $data['frontend_input']);
        self::assertArrayNotHasKey('update_product_preview_image', $data);
    }

    public function testADropdownConvertedFromASwatchStaysADropdown(): void
    {
        $data = $this->provider(input: 'select', additionalData: '{"swatch_input_type":"dropdown"}')->getData([], ['entityId' => 7]);

        self::assertSame('select', $data['frontend_input']);
    }

    private function provider(
        int $attributeId = 7,
        string $input = 'text',
        ?string $default = null,
        ?string $additionalData = null,
        bool $swatchesEnabled = true
    ): AttributeFormProvider {
        $core = (new \ReflectionClass(EavAttribute::class))->newInstanceWithoutConstructor();

        $attribute = $this->createMock(Attribute::class);
        $attribute->method('getId')->willReturn($attributeId ?: null);
        $attribute->method('load')->willReturnSelf();
        $attribute->method('getData')->willReturn([
            'attribute_id' => 7,
            'attribute_code' => 'aanbevolen_dimmer',
            'frontend_label' => 'Recommended dimmer',
            'default_value' => $default,
            'additional_data' => $additionalData,
        ]);
        $attribute->method('getDefaultValue')->willReturn($default);
        $attribute->method('getDefaultValueByInput')->willReturnCallback(
            static fn ($type) => $core->getDefaultValueByInput($type)
        );
        $attribute->method('getStoreLabels')->willReturn([3 => 'Aanbevolen dimmer']);
        $attribute->method('getFrontendInput')->willReturn($input);

        $factory = $this->createMock(AttributeFactory::class);
        $factory->method('create')->willReturn($attribute);

        $presentation = $this->createMock(Presentation::class);
        $presentation->method('getPresentationInputType')->willReturn($input);

        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('getConfigTimezone')->willReturn('Europe/Amsterdam');

        $modules = $this->createStub(ModuleManager::class);
        $modules->method('isEnabled')->willReturn($swatchesEnabled);

        return new AttributeFormProvider($factory, $presentation, $timezone, $modules);
    }
}
