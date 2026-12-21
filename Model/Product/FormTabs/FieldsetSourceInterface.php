<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\FormTabs;

/**
 * One way a module adds a fieldset to core's `product_form`.
 */
interface FieldsetSourceInterface
{
    /**
     * @return \Nebula\Theme\Model\Product\FormTabs\Fieldset[]
     */
    public function fieldsets(): array;
}
