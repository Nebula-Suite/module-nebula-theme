<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product\FormTabs;

use Closure;
use Magento\Catalog\Model\Product;
use Magento\Ui\Config\Data;
use Magento\Ui\Config\DataFactory;
use Magento\Ui\DataProvider\Modifier\ModifierInterface;
use Magento\Ui\DataProvider\Modifier\PoolInterface;
use Nebula\Theme\Model\Product\FormTabs\FormReader;
use Nebula\Theme\Model\Product\FormTabs\ModuleForm;
use Nebula\Theme\Model\Product\FormTabs\ModuleOf;
use Nebula\Theme\Model\Product\FormTabs\UnrenderedFieldsets;
use PHPUnit\Framework\TestCase;

class FormReaderTest extends TestCase
{
    public function testALaterModifierChangesWhatAnEarlierOneAdded(): void
    {
        $form = $this->read([
            ['Acme_One', static fn (array $own): array => $own + ['one' => ['v' => 'first', 'keep' => 'k']]],
            ['Acme_One', static fn (array $own): array => array_replace_recursive($own, ['one' => ['v' => 'second']])],
        ]);

        self::assertSame(['Acme_One' => ['product' => ['one' => ['v' => 'second', 'keep' => 'k']]]], $form->added);
    }

    public function testAnotherModuleChangesTheValueButTheKeyStaysWithTheFirst(): void
    {
        $form = $this->read([
            ['Acme_One', static fn (array $own): array => $own + ['one' => ['v' => 'first']]],
            ['Acme_Two', static fn (array $own): array => ['one' => ['v' => 'second', 'w' => 'new']] + $own],
        ]);

        self::assertSame(['product' => ['one' => ['v' => 'second']]], $form->added['Acme_One']);
        self::assertSame(['product' => ['one' => ['w' => 'new']]], $form->added['Acme_Two']);
    }

    public function testWhatALaterModifierRemovesIsNotAdded(): void
    {
        $form = $this->read([
            ['Acme_One', static fn (array $own): array => $own + ['one' => ['rows' => ['a', 'b'], 'gone' => 1]]],
            ['Acme_One', static fn (array $own): array => ['one' => ['rows' => ['b']]] + $own],
        ]);

        self::assertSame(['product' => ['one' => ['rows' => ['b']]]], $form->added['Acme_One']);
    }

    public function testAValueThatChangesBetweenScalarAndListTakesTheLastShape(): void
    {
        $form = $this->read([
            ['Acme_One', static fn (array $own): array => $own + ['one' => 'text', 'two' => ['x' => 1]]],
            ['Acme_One', static fn (array $own): array => ['one' => ['x' => 1], 'two' => 'text'] + $own],
        ]);

        self::assertSame(['product' => ['one' => ['x' => 1], 'two' => 'text']], $form->added['Acme_One']);
    }

    /**
     * @param array<int, array{string, \Closure}> $modifiers Module, and what its modifier makes of the product data.
     * @return \Nebula\Theme\Model\Product\FormTabs\ModuleForm
     */
    private function read(array $modifiers): ModuleForm
    {
        $instances = [];
        $modules = [];
        foreach ($modifiers as [$module, $change]) {
            $modifier = $this->modifier($change);
            $instances[] = $modifier;
            $modules[spl_object_id($modifier)] = $module;
        }
        $pool = $this->createStub(PoolInterface::class);
        $pool->method('getModifiersInstances')->willReturn($instances);
        $moduleOf = $this->createStub(ModuleOf::class);
        $moduleOf->method('modifier')->willReturnCallback(
            static fn (object $modifier): string => $modules[spl_object_id($modifier)]
        );
        $config = $this->createStub(Data::class);
        $config->method('get')->willReturn([]);
        $configFactory = $this->createStub(DataFactory::class);
        $configFactory->method('create')->willReturn($config);
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn(7);
        $product->method('getData')->willReturn(['name' => 'Stored']);

        return (new FormReader($pool, $configFactory, new UnrenderedFieldsets(), $moduleOf))->read($product, ['name']);
    }

    /**
     * @param \Closure $change
     * @return \Magento\Ui\DataProvider\Modifier\ModifierInterface
     */
    private function modifier(Closure $change): ModifierInterface
    {
        $modifier = $this->createStub(ModifierInterface::class);
        $modifier->method('modifyMeta')->willReturnArgument(0);
        $modifier->method('modifyData')->willReturnCallback(
            static fn (array $data): array => [7 => ['product' => $change($data[7]['product'])]]
        );

        return $modifier;
    }
}
