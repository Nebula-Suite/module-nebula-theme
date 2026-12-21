<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\FormTabs;

/**
 * A fieldset another module adds to core's `product_form`.
 */
final class Fieldset
{
    /**
     * @param string $name Fieldset name in the product form.
     * @param string $label Tab label as the module declares it, or the name when it declares none.
     * @param string $module Module that adds it, for example `Vendor_Tabs`.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $module
    ) {
    }
}
