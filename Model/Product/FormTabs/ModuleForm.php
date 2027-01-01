<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\FormTabs;

/**
 * The part of core's product form that other modules own, for one product.
 */
final class ModuleForm
{
    /**
     * @param array<string, mixed> $nodes Form definition node by fieldset name.
     * @param array<string, mixed> $values The product's form data.
     * @param array<string, array<string, mixed>> $added Form data each module added, by module.
     * @param string[] $failed Modules with a modifier that threw.
     */
    public function __construct(
        public readonly array $nodes,
        public readonly array $values,
        public readonly array $added,
        public readonly array $failed
    ) {
    }
}
