<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product\FormTabs;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Nebula\Theme\Model\Product\FormTabs\Fieldset;
use Nebula\Theme\Model\Product\FormTabs\ModuleTab;
use Nebula\Theme\Model\Product\FormTabs\PostedValue;
use Nebula\Theme\Model\Product\FormTabs\TabParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TabParserTest extends TestCase
{
    public function testPlainFieldsShowUnderTheNamesCorePosts(): void
    {
        $tab = $this->parse([
            'title' => self::field('input', ['label' => 'Title', 'validation' => ['required-entry' => true]]),
            'size' => self::field('select', ['options' => [['value' => 's', 'label' => 'Small']]]),
            'days' => self::field('multiselect', ['options' => [['value' => 'mo', 'label' => 'Monday']]]),
            'fragile' => self::field('checkbox', ['valueMap' => ['true' => '1', 'false' => '0']]),
            'until' => self::field('date'),
        ], ['title' => 'Box', 'days' => 'mo', 'until' => '2026-08-01 00:00:00']);

        self::assertTrue($tab->postable);
        self::assertSame([], $tab->omitted);
        self::assertSame(
            ['title', 'size', 'days', 'fragile', 'until'],
            array_map(static fn (array $field): string => substr($field['name'], 14, -1), $tab->fields)
        );
        self::assertSame(['Box', 's', ['mo'], false, '2026-08-01'], array_column($tab->fields, 'value'));
        self::assertTrue($tab->fields[0]['required']);
    }

    public function testAFieldWithItsOwnScriptIsNamedAndItsValueCarried(): void
    {
        $tab = $this->parse([
            'title' => self::field('input'),
            'map' => self::field('input', ['label' => 'Map', 'component' => 'Acme_Tabs/js/map']),
        ], ['map' => '51.1,4.2']);

        self::assertCount(1, $tab->fields);
        self::assertSame(['Map'], $tab->omitted);
        self::assertSame(['product.acme.map' => '51.1,4.2'], $tab->carried);
    }

    public function testAHiddenFieldGetsNoInputAndIsNotNamed(): void
    {
        $tab = $this->parse(['secret' => self::field('input', ['visible' => false])], ['secret' => 's']);

        self::assertSame([], $tab->fields);
        self::assertSame([], $tab->omitted);
        self::assertSame(['product.acme.secret' => 's'], $tab->carried);
    }

    public function testAFieldAModifierTakesOutLeavesNoTrace(): void
    {
        $tab = $this->parse(['gone' => self::field('input', ['componentDisabled' => true])], ['gone' => 'g']);

        self::assertSame([], $tab->fields);
        self::assertSame([], $tab->omitted);
        self::assertSame([], $tab->carried);
    }

    public function testAGreyedFieldCannotBeEdited(): void
    {
        $tab = $this->parse(['code' => self::field('input', ['disabled' => true])], []);

        self::assertTrue($tab->fields[0]['disabled']);
        self::assertNull($tab->fields[0]['useDefault']);
    }

    public function testUseDefaultStartsOnTheStoreViewState(): void
    {
        $tab = $this->parse(['code' => self::field('input', [
            'disabled' => true,
            'service' => ['template' => 'ui/form/element/helper/service'],
        ])], []);

        self::assertFalse($tab->fields[0]['disabled']);
        self::assertSame(['code' => 'code', 'value' => true], $tab->fields[0]['useDefault']);
    }

    /**
     * @param array<string, mixed> $node
     * @param array<string, mixed> $values
     */
    #[DataProvider('unpostable')]
    public function testOneValueThatCannotBePostedBackKeepsTheWholeTabNamed(array $node, array $values): void
    {
        $tab = $this->parse(['title' => self::field('input'), 'odd' => $node], $values);

        self::assertFalse($tab->postable);
        self::assertSame([], $tab->fields);
        self::assertSame([], $tab->carried);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function unpostable(): array
    {
        return [
            'rows' => [self::node(['componentType' => 'dynamicRows']), []],
            'upload' => [self::field('fileUploader'), []],
            'date that is no date' => [self::field('date'), ['odd' => '8/01/2026']],
            'date with a time' => [self::field('date', ['options' => ['showsTime' => true]]), []],
            'own script over stored rows' => [
                self::node(['componentType' => 'container', 'component' => 'Acme_Tabs/js/rows', 'dataScope' => 'odd']),
                ['odd' => [['a' => 1]]],
            ],
        ];
    }

    public function testAFieldOutsideTheFormDataIsNamedAsCoreNeverPostsIt(): void
    {
        $tab = $this->parse(['loose' => self::field('input', ['label' => 'Loose'])], [], '');

        self::assertSame([], $tab->fields);
        self::assertSame(['Loose'], $tab->omitted);
        self::assertSame([], $tab->carried);
    }

    public function testAnAttributeNebulaShowsIsSkipped(): void
    {
        $tab = $this->parse(['weight' => self::field('input')], [], 'data.product', ['weight']);

        self::assertSame([], $tab->fields);
        self::assertSame([], $tab->omitted);
    }

    public function testADatePatternWithLettersKeepsTheTabNamed(): void
    {
        $tab = $this->parse(['until' => self::field('date')], [], 'data.product.acme', [], 'd MMM y \'г\'.');

        self::assertFalse($tab->postable);
    }

    /**
     * @param array<string, mixed> $children
     * @param array<string, mixed> $values
     * @param string $scope
     * @param string[] $attributeCodes
     * @param string $datePattern
     * @return \Nebula\Theme\Model\Product\FormTabs\ModuleTab
     */
    private function parse(
        array $children,
        array $values,
        string $scope = 'data.product.acme',
        array $attributeCodes = [],
        string $datePattern = 'M/d/y'
    ): ModuleTab {
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('getDateFormat')->willReturn($datePattern);

        return (new TabParser(new PostedValue(), $timezone))->parse(
            new Fieldset('acme', 'Acme', 'Acme_Tabs'),
            self::node(['componentType' => 'fieldset', 'dataScope' => $scope]) + ['children' => $children],
            ['product' => ['acme' => $values]],
            $attributeCodes
        );
    }

    /**
     * @param string $element
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private static function field(string $element, array $config = []): array
    {
        return self::node($config + ['componentType' => 'field', 'formElement' => $element]);
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private static function node(array $config): array
    {
        return ['arguments' => ['data' => ['config' => $config]]];
    }
}
