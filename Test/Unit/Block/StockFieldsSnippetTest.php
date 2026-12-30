<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Block;

use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Nebula\Form\Block\EavForm;
use Nebula\Theme\ViewModel\StockFields;
use PHPUnit\Framework\TestCase;

/**
 * What the stock section posts, on a shop with one source and on a shop with two.
 *
 * With two sources core saves stock only from `sources[assigned_sources]`, and the save guard refills the
 * stored rows unless the section posts its `sources` marker. A renamed field or a dropped marker loses every
 * quantity a merchant types while each save still reports success, so both are pinned here, where CI runs.
 */
class StockFieldsSnippetTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/eav/snippet/stock_fields.phtml';

    private const TWO_SOURCES = [
        ['source_code' => 'default', 'name' => 'Default Source', 'quantity' => 10, 'status' => 1,
            'notify_stock_qty' => 1, 'notify_stock_qty_use_default' => '1'],
        ['source_code' => 'wh2', 'name' => 'Warehouse 2', 'quantity' => 5, 'status' => 0,
            'notify_stock_qty' => 3, 'notify_stock_qty_use_default' => '0'],
    ];

    /**
     * With two sources the rows post through the panel's model (product-sources.test.ts pins the pairs), so the
     * markup must carry no names and no hidden inputs, and must hand the component the stored rows.
     */
    public function testTwoSourcesHandTheRowsToTheModelWithoutHiddenInputs(): void
    {
        $html = $this->render(self::TWO_SOURCES);

        self::assertSame([], array_filter(
            array_keys($this->fields(self::TWO_SOURCES)),
            static fn (string $n) => str_starts_with($n, 'sources[') || $n === 'nebula_sections[]'
        ));
        self::assertSame([], $this->boundNames($html));
        self::assertSame(0, preg_match('/type="hidden"/', $html));

        $config = $this->panelConfig($html);
        self::assertSame(['default', 'wh2'], array_column($config['assigned'], 'source_code'));
        self::assertSame([10, 5], array_map('intval', array_column($config['assigned'], 'quantity')));
    }

    public function testTwoSourcesDropTheSingleQuantityAndStatus(): void
    {
        $fields = $this->fields(self::TWO_SOURCES);

        self::assertArrayNotHasKey('product[quantity_and_stock_status][qty]', $fields);
        self::assertArrayNotHasKey('product[quantity_and_stock_status][is_in_stock]', $fields);
    }

    public function testOneSourceKeepsTheSingleFieldsAndPostsNoSources(): void
    {
        $fields = $this->fields(null);

        self::assertArrayHasKey('product[quantity_and_stock_status][qty]', $fields);
        self::assertArrayHasKey('product[quantity_and_stock_status][is_in_stock]', $fields);
        self::assertArrayNotHasKey('nebula_sections[]', $fields);
        self::assertSame([], array_filter(array_keys($fields), static fn (string $n) => str_starts_with($n, 'sources[')));
    }

    /**
     * The `:name` expressions Alpine binds, since the per-source rows are rendered client-side.
     *
     * @param string $html
     * @return list<string>
     */
    private function boundNames(string $html): array
    {
        preg_match_all('/:name="([^"]*)"/', $html, $matches);

        return array_map(static fn (string $v) => html_entity_decode($v, ENT_QUOTES), $matches[1]);
    }

    /**
     * The state handed to the panel component.
     *
     * @param string $html
     * @return array<string, mixed>
     */
    private function panelConfig(string $html): array
    {
        self::assertSame(1, preg_match('/data-product-sources="([^"]*)"/', $html, $match), 'panel state');

        return json_decode(html_entity_decode($match[1], ENT_QUOTES), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testWithoutTheInventoryPermissionNothingRenders(): void
    {
        self::assertSame('', trim($this->render(null, false)));
        self::assertSame('', trim($this->render([['source_code' => 'default']], false)));
    }

    /**
     * The named controls the section renders, name => values (hidden, text, select and checkbox alike).
     *
     * @param list<array<string, mixed>>|null $sourceRows null for a single-source shop
     * @return array<string, list<string>>
     */
    private function fields(?array $sourceRows): array
    {
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8"?><div>' . $this->render($sourceRows) . '</div>', LIBXML_NOERROR);
        $fields = [];
        foreach (['input', 'select'] as $tag) {
            foreach ($document->getElementsByTagName($tag) as $control) {
                $name = $control->getAttribute('name');
                if ($name !== '') {
                    $fields[$name][] = $control->getAttribute('value');
                }
            }
        }

        return $fields;
    }

    /**
     * @param list<array<string, mixed>>|null $sourceRows
     * @param bool $canEdit whether the role holds the inventory permission
     * @return string the snippet's HTML
     */
    private function render(?array $sourceRows, bool $canEdit = true): string
    {
        $viewModel = $this->createStub(StockFields::class);
        $viewModel->method('canEdit')->willReturn($canEdit);
        $viewModel->method('getStockItem')->willReturn(null);
        $viewModel->method('getConfigValue')->willReturn('1');
        $viewModel->method('getSourceRows')->willReturn($sourceRows);
        $viewModel->method('getSourcePanelConfig')->willReturnCallback(static fn (array $rows) => [
            'assigned' => $rows, 'selectable' => [], 'notifyDefault' => 1,
        ]);

        $formBlock = $this->createStub(EavForm::class);
        $formBlock->method('isQtyProduct')->willReturn(true);
        $formBlock->method('getFieldValue')->willReturn('simple');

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

        return $html;
    }
}
