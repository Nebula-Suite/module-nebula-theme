<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\View;

use Magento\Framework\DataObject;
use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Template;
use Nebula\Theme\ViewModel\TierPrices;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TierPriceQtyTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/eav/snippet/tier_prices.phtml';

    /**
     * @return array<string, array{string, string}>
     */
    public static function quantities(): array
    {
        return [
            'whole quantity' => ['5.0000', '5'],
            'trailing zero in a whole number' => ['100.0000', '100'],
            'decimal quantity' => ['1.5000', '1.5'],
            'full precision' => ['0.1234', '0.1234'],
        ];
    }

    #[DataProvider('quantities')]
    public function testQuantityShowsWithoutPaddingZeros(string $stored, string $shown): void
    {
        self::assertStringContainsString('"price_qty":"' . $shown . '"', $this->render($stored));
    }

    public function testQuantityInputAcceptsAnyStorableQuantityAboveZero(): void
    {
        $html = $this->render('0.5000');

        self::assertStringContainsString('min="0" step="any"', $html);
        self::assertStringContainsString('data-validate="required|number|min:0.0001"', $html);
    }

    private function render(string $qty): string
    {
        $viewModel = $this->createStub(TierPrices::class);
        $viewModel->method('getCustomerGroups')->willReturn([]);
        $viewModel->method('getWebsites')->willReturn([]);

        $block = $this->createStub(Template::class);
        $block->method('getData')->willReturnMap([
            ['view_model', null, $viewModel],
            ['entity', null, new DataObject(['tier_price' => [['price_qty' => $qty, 'price' => '10.000000']]])],
        ]);

        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);
        $escaper->method('escapeHtmlAttr')->willReturnArgument(0);
        $escaper->method('escapeJs')->willReturnArgument(0);

        return (static function (Template $block, Escaper $escaper): string {
            ob_start();
            include self::TEMPLATE;

            return (string) ob_get_clean();
        })($block, $escaper);
    }
}
