<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product\FormTabs;

use Magento\Catalog\Model\Locator\LocatorInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Nebula\Theme\Model\Product\FormTabs\Fieldset;
use Nebula\Theme\Model\Product\FormTabs\FormReader;
use Nebula\Theme\Model\Product\FormTabs\ModuleForm;
use Nebula\Theme\Model\Product\FormTabs\ModuleTabs;
use Nebula\Theme\Model\Product\FormTabs\PostedValue;
use Nebula\Theme\Model\Product\FormTabs\TabParser;
use Nebula\Theme\Model\Product\FormTabs\UnrenderedFieldsets;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class ModuleTabsTest extends TestCase
{
    public function testDataWithoutAFieldIsCarriedButNotDataNebulaPosts(): void
    {
        $tabs = $this->tabs(['one' => 'input'], ['Acme_One' => [
            'product' => ['one' => ['x' => 'shown', 'extra' => ['n' => null, 'f' => false]], 'stock_data' => ['qty' => 1]],
            'links' => ['related' => [1]],
            'one_note' => 'n',
        ]]);

        self::assertCount(1, $tabs->tabs()[0]->fields);
        self::assertSame(['product[one][extra][f]' => 'false', 'one_note' => 'n'], $tabs->carried());
    }

    public function testOneTabWithRowsKeepsEveryTabOfThatModuleNamed(): void
    {
        $tabs = $this->tabs(['one' => 'input', 'one_rows' => 'dynamicRows', 'two' => 'input'], [
            'Acme_One' => ['product' => ['one' => ['extra' => 'e']]],
        ]);

        self::assertSame([0, 0, 1], array_map(static fn ($tab): int => count($tab->fields), $tabs->tabs()));
        self::assertSame([], $tabs->carried());
    }

    public function testAModuleThatThrewIsOnlyNamed(): void
    {
        $tabs = $this->tabs(['one' => 'input', 'two' => 'input'], [], ['Acme_One']);

        self::assertSame([0, 1], array_map(static fn ($tab): int => count($tab->fields), $tabs->tabs()));
    }

    public function testAFormThatCannotBeReadIsLoggedAndEveryTabNamed(): void
    {
        $reader = $this->createStub(FormReader::class);
        $reader->method('read')->willThrowException(new RuntimeException('broken'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(self::stringContains('broken'));

        $tabs = $this->moduleTabs([new Fieldset('one', 'One', 'Acme_One')], $reader, $logger);

        self::assertSame([], $tabs->tabs()[0]->fields);
        self::assertSame([], $tabs->carried());
    }

    public function testNothingIsReadWithoutTabsOfOtherModules(): void
    {
        $reader = $this->createMock(FormReader::class);
        $reader->expects(self::never())->method('read');

        self::assertSame([], $this->moduleTabs([], $reader)->tabs());
    }

    /**
     * @param array<string, string> $elements Element of the one field by fieldset; the module follows the name.
     * @param array<string, array<string, mixed>> $added
     * @param string[] $failed
     * @return \Nebula\Theme\Model\Product\FormTabs\ModuleTabs
     */
    private function tabs(array $elements, array $added, array $failed = []): ModuleTabs
    {
        $fieldsets = [];
        $nodes = [];
        foreach ($elements as $name => $element) {
            $fieldsets[] = new Fieldset($name, $name, 'Acme_' . ucfirst(explode('_', $name)[0]));
            $field = $element === 'dynamicRows'
                ? ['componentType' => $element]
                : ['componentType' => 'field', 'formElement' => $element];
            $nodes[$name] = [
                'arguments' => ['data' => ['config' => [
                    'componentType' => 'fieldset',
                    'dataScope' => 'data.product.' . $name,
                ]]],
                'children' => ['x' => ['arguments' => ['data' => ['config' => $field]]]],
            ];
        }
        $reader = $this->createStub(FormReader::class);
        $reader->method('read')->willReturn(new ModuleForm($nodes, [], $added, $failed));

        return $this->moduleTabs($fieldsets, $reader);
    }

    /**
     * @param \Nebula\Theme\Model\Product\FormTabs\Fieldset[] $fieldsets
     * @param \Nebula\Theme\Model\Product\FormTabs\FormReader $reader
     * @param \Psr\Log\LoggerInterface|null $logger
     * @return \Nebula\Theme\Model\Product\FormTabs\ModuleTabs
     */
    private function moduleTabs(array $fieldsets, FormReader $reader, ?LoggerInterface $logger = null): ModuleTabs
    {
        $unrendered = $this->createStub(UnrenderedFieldsets::class);
        $unrendered->method('list')->willReturn($fieldsets);
        $product = $this->createStub(Product::class);
        $product->method('getAttributes')->willReturn([]);
        $locator = $this->createStub(LocatorInterface::class);
        $locator->method('getProduct')->willReturn($product);
        $values = new PostedValue();

        return new ModuleTabs(
            $unrendered,
            $reader,
            new TabParser($values, $this->createStub(TimezoneInterface::class)),
            $values,
            $locator,
            $logger ?? $this->createStub(LoggerInterface::class)
        );
    }
}
