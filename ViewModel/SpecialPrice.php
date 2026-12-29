<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Form\Block\EavForm;
use Nebula\Form\Model\Field\EavScope;

/**
 * The special price block's stored values and store view scope. The block renders its own inputs, so the
 * generic field row's date format and "Use Default Value" box never reach them.
 */
class SpecialPrice implements ArgumentInterface
{
    public function __construct(
        private readonly EavScope $eavScope
    ) {
    }

    /**
     * Whether a field follows the default at this store view, as core's "Use Default Value" box shows it.
     *
     * @param EavForm $form
     * @param string $code
     * @return bool|null Null where core offers no box: the default scope, a new product, a global attribute.
     */
    public function inheritsDefault(EavForm $form, string $code): ?bool
    {
        $attribute = $form->getAttribute($code);

        return $attribute === null
            ? null
            : $this->eavScope->inheritsDefault($form->getEntityTypeCode(), $form->getEntity(), $attribute);
    }

    /**
     * A stored date as a date input takes it. The input drops a value with a time, and the save then clears it.
     *
     * @param mixed $value
     * @return string
     */
    public function dateValue(mixed $value): string
    {
        if (!is_string($value) || $value === '') {
            return '';
        }

        try {
            return (new \DateTimeImmutable($value))->format('Y-m-d');
        } catch (\Exception) {
            return '';
        }
    }
}
