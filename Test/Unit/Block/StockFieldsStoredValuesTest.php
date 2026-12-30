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
 * An unchanged save must not zero a product's stock.
 *
 * Core's ProcessInventoryDataObserver drops a quantity_and_stock_status value equal to the stored one and
 * expects `stock_data` to carry it, as core's form does. The stock section posted only the use_config flags
 * under `stock_data`, so every save that left the quantity alone stored qty 0, out of stock, and said
 * "You saved the product." The quantity and status controls now name a second field in `data-also-posts-as`,
 * which the stock component posts on submit (its serializer is covered by stock-fields.test.ts).
 */
class StockFieldsStoredValuesTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/eav/snippet/stock_fields.phtml';

    public function testTheVisibleControlsAlsoPostUnderStockData(): void
    {
        $controls = $this->controls($this->stockItem(7, 64.0, 1), true);

        self::assertSame('product[stock_data][qty]', $controls['product[quantity_and_stock_status][qty]']['also'] ?? null);
        self::assertSame('64', $controls['product[quantity_and_stock_status][qty]']['value']);
        self::assertSame(
            'product[stock_data][is_in_stock]',
            $controls['product[quantity_and_stock_status][is_in_stock]']['also'] ?? null
        );
    }

    public function testATypeWithoutQuantityCarriesOnlyItsStatus(): void
    {
        $controls = $this->controls($this->stockItem(7, 0.0, 0), false);

        self::assertArrayNotHasKey('product[quantity_and_stock_status][qty]', $controls);
        self::assertSame(
            'product[stock_data][is_in_stock]',
            $controls['product[quantity_and_stock_status][is_in_stock]']['also'] ?? null
        );
    }

    /** The owner ruled out hidden inputs for this: the second name rides on the visible control. */
    public function testTheSectionHasNoHiddenInputs(): void
    {
        $controls = $this->controls($this->stockItem(7, 64.0, 1), true);

        self::assertSame([], array_keys(array_filter($controls, static fn (array $c) => $c['type'] === 'hidden')));
    }

    private function stockItem(int $itemId, float $qty, int $inStock): Item
    {
        $item = $this->createStub(Item::class);
        $item->method('getItemId')->willReturn($itemId);
        $item->method('getQty')->willReturn($qty);
        $item->method('getIsInStock')->willReturn($inStock);

        return $item;
    }

    /**
     * The named controls the section renders: name => type, value and the second name they post under.
     *
     * @param Item|null $stockItem
     * @param bool $isQtyProduct
     * @return array<string, array{type: string, value: string, also: string|null}>
     */
    private function controls(?Item $stockItem, bool $isQtyProduct): array
    {
        $viewModel = $this->createStub(StockFields::class);
        $viewModel->method('canEdit')->willReturn(true);
        $viewModel->method('getStockItem')->willReturn($stockItem);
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

        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_NOERROR);
        $fields = [];
        foreach (['input', 'select'] as $tag) {
            foreach ($document->getElementsByTagName($tag) as $control) {
                if ($control->getAttribute('name') !== '') {
                    $fields[$control->getAttribute('name')] = [
                        'type' => $control->getAttribute('type'),
                        'value' => $control->getAttribute('value'),
                        'also' => $control->hasAttribute('data-also-posts-as')
                            ? $control->getAttribute('data-also-posts-as')
                            : null,
                    ];
                }
            }
        }

        return $fields;
    }
}
