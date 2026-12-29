<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\View;

use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Template;
use Nebula\Theme\ViewModel\SeoPreview;
use PHPUnit\Framework\TestCase;

/**
 * The Google preview has no review data, so it must not show a rating.
 */
class SeoPreviewRatingTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/eav/snippet/seo_preview.phtml';

    public function testThePreviewInventsNoRating(): void
    {
        $html = $this->render([]);

        self::assertStringContainsString('Preview updates as you type in the SEO fields.', $html);
        self::assertStringNotContainsString('<svg', $html);
        self::assertStringNotContainsString('Rating:', $html);
    }

    /**
     * @param array<string, mixed> $section
     * @return string
     */
    private function render(array $section): string
    {
        $viewModel = $this->createStub(SeoPreview::class);
        $viewModel->method('getBaseUrl')->willReturn('https://shop.test');
        $viewModel->method('getUrlSuffix')->willReturn('');

        $block = $this->createStub(Template::class);
        $block->method('getData')->willReturnMap([
            ['view_model', null, $viewModel],
            ['entity', null, null],
            ['entity_data', null, []],
            ['section', null, $section + ['entity_type' => 'nebula_landing_page']],
        ]);

        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);
        $escaper->method('escapeHtmlAttr')->willReturnArgument(0);
        $escaper->method('escapeJs')->willReturnArgument(0);
        $escaper->method('escapeUrl')->willReturnArgument(0);

        return (static function (Template $block, Escaper $escaper): string {
            ob_start();
            include self::TEMPLATE;

            return (string) ob_get_clean();
        })($block, $escaper);
    }
}
