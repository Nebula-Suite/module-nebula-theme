<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product\FormTabs;

use Magento\Framework\Module\Dir\Reader;
use Magento\Framework\Module\Dir\ReverseResolver;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Ui\DataProvider\Modifier\ModifierInterface;
use Magento\Ui\DataProvider\Modifier\PoolInterface;
use Nebula\Theme\Model\Product\FormTabs\Fieldset;
use Nebula\Theme\Model\Product\FormTabs\FieldsetSourceInterface;
use Nebula\Theme\Model\Product\FormTabs\ModifierFieldsetSource;
use Nebula\Theme\Model\Product\FormTabs\ModuleOf;
use Nebula\Theme\Model\Product\FormTabs\UnrenderedFieldsets;
use Nebula\Theme\Model\Product\FormTabs\XmlFieldsetSource;
use PHPUnit\Framework\TestCase;

/**
 * Nebula replaces core's product form, so a fieldset another module adds to it has no place on the page.
 */
class UnrenderedFieldsetsTest extends TestCase
{
    public function testAModifierFieldsetIsReportedWithItsLabelAndModule(): void
    {
        $modifier = new class implements ModifierInterface {
            public function modifyData(array $data): array
            {
                return $data;
            }

            public function modifyMeta(array $meta): array
            {
                $meta['vendor_extra'] = ['arguments' => ['data' => ['config' => [
                    'componentType' => 'fieldset',
                    'label' => 'Extra data',
                ]]]];
                $meta['vendor_field'] = ['arguments' => ['data' => ['config' => ['componentType' => 'field']]]];

                return $meta;
            }
        };

        $found = $this->modifierSource([$modifier], 'Vendor_Tabs')->fieldsets();

        self::assertEquals([new Fieldset('vendor_extra', 'Extra data', 'Vendor_Tabs')], $found);
    }

    public function testAModifierThatThrowsOnAnEmptyFormAddsNothing(): void
    {
        $modifier = new class implements ModifierInterface {
            public function modifyData(array $data): array
            {
                return $data;
            }

            public function modifyMeta(array $meta): array
            {
                throw new \LogicException('Needs the general fieldset core builds.');
            }
        };

        self::assertSame([], $this->modifierSource([$modifier], 'Vendor_Tabs')->fieldsets());
    }

    public function testATopLevelXmlFieldsetIsReportedAndANestedOneIsNot(): void
    {
        $dir = sys_get_temp_dir() . '/nebula-product-tabs-' . uniqid();
        mkdir($dir . '/adminhtml/ui_component', 0777, true);
        file_put_contents($dir . '/adminhtml/ui_component/product_form.xml', <<<'XML'
<form>
    <fieldset name="vendor_tab"><settings><label translate="true">Vendor tab</label></settings>
        <fieldset name="inner"><settings><label>Inner</label></settings></fieldset>
    </fieldset>
    <fieldset name="no_label"/>
</form>
XML);
        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('getNames')->willReturn(['Vendor_Tabs', 'Vendor_Plain']);
        $reader = $this->createStub(Reader::class);
        $reader->method('getModuleDir')->willReturnCallback(
            static fn (string $type, string $module): string => $module === 'Vendor_Tabs' ? $dir : $dir . '/none'
        );

        $found = (new XmlFieldsetSource($moduleList, $reader))->fieldsets();

        unlink($dir . '/adminhtml/ui_component/product_form.xml');
        self::assertEquals(
            [new Fieldset('vendor_tab', 'Vendor tab', 'Vendor_Tabs'), new Fieldset('no_label', 'no_label', 'Vendor_Tabs')],
            $found
        );
    }

    public function testMagentoNebulaAndMageOsFieldsetsAreLeftOutAndDuplicatesCollapse(): void
    {
        $source = $this->source([
            new Fieldset('review', 'Reviews', 'Magento_Review'),
            new Fieldset('mine', 'Mine', 'Nebula_Pro'),
            new Fieldset('os', 'Os', 'MageOS_Thing'),
            new Fieldset('b_tab', 'B tab', 'Vendor_B'),
            new Fieldset('a_tab', 'A tab', 'Vendor_A'),
        ]);

        $list = (new UnrenderedFieldsets([$source, $source]))->list();

        self::assertSame(['Vendor_A', 'Vendor_B'], array_map(static fn (Fieldset $f): string => $f->module, $list));
    }

    /**
     * @param \Magento\Ui\DataProvider\Modifier\ModifierInterface[] $modifiers
     * @param string $module
     * @return \Nebula\Theme\Model\Product\FormTabs\ModifierFieldsetSource
     */
    private function modifierSource(array $modifiers, string $module): ModifierFieldsetSource
    {
        $pool = $this->createStub(PoolInterface::class);
        $pool->method('getModifiersInstances')->willReturn($modifiers);
        $resolver = $this->createStub(ReverseResolver::class);
        $resolver->method('getModuleName')->willReturn($module);

        return new ModifierFieldsetSource($pool, new ModuleOf($resolver));
    }

    /**
     * @param \Nebula\Theme\Model\Product\FormTabs\Fieldset[] $fieldsets
     * @return \Nebula\Theme\Model\Product\FormTabs\FieldsetSourceInterface
     */
    private function source(array $fieldsets): FieldsetSourceInterface
    {
        $source = $this->createStub(FieldsetSourceInterface::class);
        $source->method('fieldsets')->willReturn($fieldsets);

        return $source;
    }
}
