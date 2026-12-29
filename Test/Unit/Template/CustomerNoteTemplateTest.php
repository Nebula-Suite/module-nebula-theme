<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Template;

use Magento\Framework\DataObject;
use Magento\Framework\Escaper;
use Nebula\Theme\ViewModel\CustomerNote;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The field has to hold the exact stored text, or an untouched form counts as an edit.
 */
class CustomerNoteTemplateTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/customer/snippet/note.phtml';

    /**
     * @return array<string, array{string}>
     */
    public static function notes(): array
    {
        return [
            'entity' => ['Typed as &amp; and &lt;b&gt;'],
            'markup' => ['</textarea><script>alert(1)</script>'],
            'plain' => ["Tom & Jerry's \"note\"\nSecond line"],
        ];
    }

    #[DataProvider('notes')]
    public function testTheFieldHoldsTheStoredText(string $note): void
    {
        $html = $this->render($note);

        self::assertSame(1, preg_match('~<textarea[^>]*>(.*?)</textarea>~s', $html, $match));
        self::assertStringNotContainsString('<', $match[1]);
        self::assertSame($note, html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * @param string $note
     * @return string
     */
    private function render(string $note): string
    {
        $viewModel = $this->createStub(CustomerNote::class);
        $viewModel->method('isAllowed')->willReturn(true);
        $viewModel->method('getNote')->willReturn($note);
        $viewModel->method('getFieldName')->willReturn('nebula_customer_note');

        $escaper = $this->createPartialMock(Escaper::class, ['escapeHtmlAttr']);
        $escaper->method('escapeHtmlAttr')->willReturnArgument(0);

        $block = new DataObject(['form_block' => new DataObject(['entity_id' => 1]), 'view_model' => $viewModel]);

        ob_start();
        include self::TEMPLATE;

        return (string) ob_get_clean();
    }
}
