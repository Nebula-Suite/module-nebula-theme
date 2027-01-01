<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A new CMS block starts as in core: enabled and on all store views.
 */
class CmsBlockEditDefinitionTest extends TestCase
{
    /**
     * Store View is required and nothing fills it on a new block, so the client refuses the submit
     * ("Store View is required") and no request is sent. Core starts the field on All Store Views (0).
     *
     * @return array<string, array{string}>
     */
    public static function definitions(): array
    {
        return ['flat' => ['cms_block_edit'], 'tabbed' => ['cms_block_edit_tabs']];
    }

    #[DataProvider('definitions')]
    public function testANewBlockStartsOnAllStoreViews(string $id): void
    {
        $field = $this->generalField($id, 'store_id');

        self::assertTrue($field['required']);
        self::assertSame('0', $field['default'] ?? null);
    }

    #[DataProvider('definitions')]
    public function testANewBlockStartsEnabled(string $id): void
    {
        self::assertSame('1', $this->generalField($id, 'is_active')['default'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    private function generalField(string $id, string $key): array
    {
        $file = dirname(__DIR__, 2) . '/view/adminhtml/form/' . $id . '.json';
        $definition = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        return $definition['fieldsets']['general']['fields'][$key];
    }
}
