<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A form asks for the right of the core controller behind it, so it shows exactly where core lets the page open.
 */
class FormRightsTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function forms(): array
    {
        return [
            'integration' => ['integration_edit', 'Magento_Integration::integrations'],
            'catalog price rule' => ['catalog_rule_edit', 'Magento_CatalogRule::promo_catalog'],
        ];
    }

    #[DataProvider('forms')]
    public function testTheFormAsksForTheRightOfItsPage(string $id, string $right): void
    {
        $file = dirname(__DIR__, 2) . '/view/adminhtml/form/' . $id . '.json';
        $definition = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame($right, $definition['acl']);
    }
}
