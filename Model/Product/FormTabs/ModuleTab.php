<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\FormTabs;

/**
 * What the Nebula product form can do with one tab of another module.
 */
final class ModuleTab
{
    /**
     * @param \Nebula\Theme\Model\Product\FormTabs\Fieldset $fieldset
     * @param array<int, array<string, mixed>> $fields Fields to render, as `EavFieldRenderer::renderPlain()` takes them.
     * @param array<string, string> $carried Posted value by dotted path, of fields that do not render.
     * @param string[] $omitted Labels of the fields that do not render and that the merchant would miss.
     * @param bool $postable False when a value in the tab cannot be posted the way core's form posts it.
     */
    public function __construct(
        public readonly Fieldset $fieldset,
        public readonly array $fields,
        public readonly array $carried,
        public readonly array $omitted,
        public readonly bool $postable
    ) {
    }
}
