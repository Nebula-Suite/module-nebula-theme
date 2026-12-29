<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Block;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Template;
use Nebula\Form\Block\EavForm;
use Nebula\Form\Model\Field\EavScope;
use Nebula\Theme\ViewModel\SpecialPrice;
use PHPUnit\Framework\TestCase;

/**
 * The special price block saves what is stored: dates in the form a date input accepts, and core's
 * `use_default` flag for each field at a store view.
 */
class SpecialPriceSnippetTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/eav/snippet/special_price.phtml';
    private const CODES = ['special_price', 'special_from_date', 'special_to_date'];

    public function testStoredDatesReachTheDateInputsWithoutATime(): void
    {
        $html = $this->render(array_fill_keys(self::CODES, null));

        self::assertStringContainsString('value="2026-01-01"', $html);
        self::assertStringContainsString('value="2027-01-31"', $html);
        self::assertStringNotContainsString('00:00:00', $html);
    }

    public function testEachFieldCarriesItsOwnUseDefaultAtStoreView(): void
    {
        $html = $this->render(['special_price' => true, 'special_from_date' => false, 'special_to_date' => true]);

        self::assertStringContainsString('nebulaField_checkbox({"fieldName":"use_default[special_price]","value":true})', $html);
        self::assertStringContainsString('nebulaField_checkbox({"fieldName":"use_default[special_from_date]","value":false})', $html);
        self::assertStringContainsString('nebulaField_checkbox({"fieldName":"use_default[special_to_date]","value":true})', $html);
    }

    public function testNoBoxWhereCoreOffersNone(): void
    {
        $html = $this->render(array_fill_keys(self::CODES, null));

        self::assertStringNotContainsString('use_default', $html);
        self::assertStringNotContainsString('Use Default Value', $html);
    }

    public function testSwitchingOffAndOnAgainBringsTheBoxBack(): void
    {
        $html = $this->render(array_fill_keys(self::CODES, true));

        self::assertStringContainsString('otherUseDefault: false', $html);
        self::assertSame(1, substr_count($html, '[value, otherUseDefault] = [otherUseDefault, value]'));
    }

    public function testAnInheritingStoreViewDoesNotSendAnEmptyPrice(): void
    {
        $html = $this->render(array_fill_keys(self::CODES, true), null);

        // Read from the box as the form is collected: a value set without an `input` event still counts.
        self::assertStringContainsString('addEventListener(\'formdata\'', $html);
        self::assertStringContainsString(
            'if (enabled && $el.value === \'\' && $data.value !== true) event.formData.delete($el.name)',
            $html
        );
        self::assertStringNotContainsString('@input', $html);
    }

    public function testAnEmptyPriceIsSentEverywhereElse(): void
    {
        $ownEmptyValue = $this->render(array_fill_keys(self::CODES, false), null);
        $defaultScope = $this->render(array_fill_keys(self::CODES, null), null);
        $storedPrice = $this->render(array_fill_keys(self::CODES, true));

        foreach ([$ownEmptyValue, $defaultScope, $storedPrice] as $html) {
            self::assertStringNotContainsString('formdata', $html);
        }
    }

    /**
     * @param array<string, bool|null> $inherits
     * @param string|null $specialPrice
     * @return string
     */
    private function render(array $inherits, ?string $specialPrice = '9.876500'): string
    {
        $scope = $this->createStub(EavScope::class);
        $scope->method('inheritsDefault')->willReturnCallback(
            static fn (string $type, $entity, AbstractAttribute $attribute): ?bool => $inherits[$attribute->getAttributeCode()]
        );
        $form = $this->createStub(EavForm::class);
        $form->method('getEntityTypeCode')->willReturn('catalog_product');
        $form->method('getAttribute')->willReturnCallback(function (string $code): AbstractAttribute {
            $attribute = $this->createStub(AbstractAttribute::class);
            $attribute->method('getAttributeCode')->willReturn($code);

            return $attribute;
        });
        $product = $this->createStub(Product::class);
        $product->method('getData')->willReturnMap([
            ['special_price', null, $specialPrice],
            ['special_from_date', null, '2026-01-01 00:00:00'],
            ['special_to_date', null, '2027-01-31 00:00:00'],
        ]);
        $block = $this->createStub(Template::class);
        $block->method('getData')->willReturnMap([
            ['view_model', null, new SpecialPrice($scope)],
            ['entity', null, $product],
            ['form_block', null, $form],
        ]);
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnCallback(static fn ($v) => (string) $v);
        $escaper->method('escapeHtmlAttr')->willReturnCallback(static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES));

        ob_start();
        try {
            (static function (Template $block, Escaper $escaper): void {
                include self::TEMPLATE;
            })($block, $escaper);
        } finally {
            $html = (string) ob_get_clean();
        }

        return html_entity_decode($html, ENT_QUOTES);
    }
}
