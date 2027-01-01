<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit;

use Nebula\Form\Model\Field\EavFieldRenderer;
use Nebula\Theme\Model\Product\RefusedNewProduct;
use PHPUnit\Framework\TestCase;

/**
 * Which of this repository's form definitions get the product-form select rule.
 */
class ProductEditDefinitionsTest extends TestCase
{
    /**
     * The rule is derived from the save address, so it reaches both product layouts and not bulk edit.
     *
     * The tabs setting swaps in a second definition; a rule keyed on one file brought the empty
     * Visibility choice back on the other. Bulk edit shares the renderer and keeps #409's placeholder.
     */
    public function testBothProductLayoutsFollowTheSourceAndBulkEditDoesNot(): void
    {
        $follows = array_map(
            static fn (array $definition): bool => EavFieldRenderer::selectsFollowSource($definition),
            $this->definitions()
        );

        self::assertTrue($follows['catalog_product_edit'] ?? null);
        self::assertTrue($follows['catalog_product_edit_tabs'] ?? null);
        self::assertFalse($follows['catalog_product_action_attribute'] ?? null);
    }

    /**
     * Core's product form starts these from store config on a new product: `page_layout` from the default
     * product layout (`Eav::getAttributeDefaultValue()`), and the SKU and meta fields through the name masks
     * (`General::customizeNameListeners()`). Both layouts need them, or the tabs setting drops them.
     */
    public function testBothProductLayoutsStartTheFieldsCoreTakesFromConfig(): void
    {
        $expected = [
            'page_layout' => ['defaultConfig' => 'web/default_layouts/default_product_layout'],
            // Only the SKU refills at once when cleared (core's `autoImportIfEmpty`).
            'sku' => ['maskConfig' => 'catalog/fields_masks/sku', 'maskRefillsWhenCleared' => true],
            'meta_title' => ['maskConfig' => 'catalog/fields_masks/meta_title'],
            'meta_keyword' => ['maskConfig' => 'catalog/fields_masks/meta_keyword'],
            'meta_description' => ['maskConfig' => 'catalog/fields_masks/meta_description'],
        ];
        $definitions = $this->definitions();

        foreach (['catalog_product_edit', 'catalog_product_edit_tabs'] as $id) {
            $overrides = $definitions[$id]['overrides']['fields'] ?? [];
            foreach ($expected as $code => $keys) {
                self::assertSame($keys, array_intersect_key($overrides[$code] ?? [], $keys), $id . ': ' . $code);
            }
        }
    }

    /**
     * Core's form shows a configurable's Price and Tax Class (Price disabled while it has variations, which the
     * variation editor drives), and hides the rest of pricing behind Advanced Pricing, which it never shows
     * for a configurable (`ConfigurablePrice::modifyMeta()`).
     */
    public function testBothProductLayoutsGiveAConfigurableCoresPricingFields(): void
    {
        foreach (['catalog_product_edit', 'catalog_product_edit_tabs'] as $id) {
            $section = $this->findSection($this->definitions()[$id] ?? [], 'configurable_pricing');
            self::assertSame(['price', 'tax_class_id'], $section['fields'] ?? null, $id);
        }
    }

    /** Without the marker in the post, the input of a refused save cannot be matched to the form and is dropped. */
    public function testBothProductLayoutsPostWhichNewProductTheyAre(): void
    {
        foreach (['catalog_product_edit', 'catalog_product_edit_tabs'] as $id) {
            self::assertSame(
                RefusedNewProduct::CONTEXT_FIELD,
                $this->definitions()[$id]['settings']['hiddenInputs'][RefusedNewProduct::CONTEXT_FIELD] ?? null,
                $id
            );
        }
    }

    /**
     * A section by id, wherever it sits in the layout tree.
     *
     * @param array<mixed> $node
     * @return array<string, mixed>|null
     */
    private function findSection(array $node, string $id): ?array
    {
        if (($node['id'] ?? null) === $id && ($node['type'] ?? null) === 'section') {
            return $node;
        }
        foreach ($node as $child) {
            if (is_array($child) && ($found = $this->findSection($child, $id)) !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Read every module's admin form definition.
     *
     * @return array<string, array<string, mixed>> Definitions keyed by form id
     */
    private function definitions(): array
    {
        $files = glob(dirname(__DIR__, 3) . '/*/view/adminhtml/form/*.json');
        self::assertNotEmpty($files, 'no form definitions found; the glob no longer matches the module layout');

        $definitions = [];
        foreach ($files as $file) {
            $definitions[basename($file, '.json')] = json_decode(
                (string) file_get_contents($file),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        }

        return $definitions;
    }
}
