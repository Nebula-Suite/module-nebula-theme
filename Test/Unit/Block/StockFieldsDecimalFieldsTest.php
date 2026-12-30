<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Block;

use Magento\CatalogInventory\Model\Stock\Item;
use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Nebula\Form\Block\EavForm;
use Nebula\Theme\ViewModel\StockFields;
use PHPUnit\Framework\TestCase;

/**
 * Decimal quantities and quantity increments on the stock section.
 *
 * Core's StockDataFilter stores 0 for `is_decimal_divided` whenever it is not posted, so a value set through an
 * import or the API was wiped by the next save here. `qty_increments` could not be set at all, although its
 * enabling flag could.
 */
class StockFieldsDecimalFieldsTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/eav/snippet/stock_fields.phtml';

    public function testTheSectionPostsDecimalAndIncrementFields(): void
    {
        [$names] = $this->render(true);

        foreach (['is_qty_decimal', 'is_decimal_divided', 'qty_increments', 'use_config_qty_increments'] as $field) {
            self::assertContains("product[stock_data][$field]", $names, $field);
        }
    }

    public function testTheFieldsStartFromTheStoredValues(): void
    {
        [, $config] = $this->render(true);

        self::assertSame(1, $config['isQtyDecimal']['value']);
        self::assertSame(1, $config['isDecimalDivided']['value']);
        self::assertEquals(2.5, $config['qtyIncrements']['value']);
        self::assertFalse($config['qtyIncrements']['useConfig']);
        // Read through core's getter: the magic getEnableQtyInc() has no data key and always read 0.
        self::assertSame(1, $config['enableQtyIncrements']['value']);
        self::assertFalse($config['enableQtyIncrements']['useConfig']);
    }

    public function testATypeWithoutQuantityHasNoDecimalFields(): void
    {
        [$names] = $this->render(false);

        self::assertNotContains('product[stock_data][is_qty_decimal]', $names);
        self::assertNotContains('product[stock_data][is_decimal_divided]', $names);
    }

    /**
     * @param bool $isQtyProduct
     * @return array{0: list<string>, 1: array<string, mixed>} the posted names and the component's config
     */
    private function render(bool $isQtyProduct): array
    {
        $item = $this->createStub(Item::class);
        $item->method('getItemId')->willReturn(7);
        $item->method('getQty')->willReturn(12.5);
        $item->method('getIsInStock')->willReturn(1);
        $item->method('getIsQtyDecimal')->willReturn(true);
        $item->method('getIsDecimalDivided')->willReturn(true);
        $item->method('getQtyIncrements')->willReturn(2.5);
        $item->method('getUseConfigQtyIncrements')->willReturn(false);
        $item->method('getEnableQtyIncrements')->willReturn(true);
        $item->method('getUseConfigEnableQtyInc')->willReturn(false);

        $viewModel = $this->createStub(StockFields::class);
        $viewModel->method('canEdit')->willReturn(true);
        $viewModel->method('getStockItem')->willReturn($item);
        $viewModel->method('getConfigValue')->willReturn('1');
        $formBlock = $this->createStub(EavForm::class);
        $formBlock->method('isQtyProduct')->willReturn($isQtyProduct);
        $block = $this->createStub(Template::class);
        $block->method('getData')->willReturnMap([
            ['view_model', null, $viewModel],
            ['entity', null, null],
            ['form_block', null, $formBlock],
        ]);
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnCallback(static fn ($v) => (string) $v);
        $escaper->method('escapeHtmlAttr')->willReturnCallback(static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES));
        $secureRenderer = $this->createStub(SecureHtmlRenderer::class);
        $secureRenderer->method('renderTag')->willReturn('');

        ob_start();
        try {
            (static function (Template $block, Escaper $escaper, SecureHtmlRenderer $secureRenderer): void {
                include self::TEMPLATE;
            })($block, $escaper, $secureRenderer);
        } finally {
            $html = (string) ob_get_clean();
        }

        preg_match_all('/\sname="([^"]+)"/', $html, $names);
        self::assertSame(1, preg_match('/nebulaStockFields\(([^)]*)\)/', $html, $json), 'component config');

        return [
            array_map(static fn (string $n) => html_entity_decode($n, ENT_QUOTES), $names[1]),
            json_decode(html_entity_decode($json[1], ENT_QUOTES), true, 512, JSON_THROW_ON_ERROR),
        ];
    }
}
