<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\FormTabs;

use Magento\Framework\Module\Dir\ReverseResolver;
use ReflectionClass;

/**
 * Finds the module a product form modifier belongs to.
 */
class ModuleOf
{
    /**
     * @param \Magento\Framework\Module\Dir\ReverseResolver $reverseResolver
     */
    public function __construct(private readonly ReverseResolver $reverseResolver)
    {
    }

    /**
     * @param object $modifier
     * @return string|null Null when the class lives in no registered module.
     */
    public function modifier(object $modifier): ?string
    {
        $class = new ReflectionClass($modifier);
        if (str_ends_with($class->getName(), '\\Interceptor') && $class->getParentClass() !== false) {
            $class = $class->getParentClass();
        }
        $file = $class->getFileName();

        return $file === false ? null : $this->reverseResolver->getModuleName($file);
    }
}
