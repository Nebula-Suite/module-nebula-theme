<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Theme\Model\Product\FormTabs\ModuleTab;
use Nebula\Theme\Model\Product\FormTabs\ModuleTabs as Tabs;

/**
 * ViewModel for the `module_tabs` snippet: the product form tabs of other modules that Nebula can show.
 */
class ModuleTabs implements ArgumentInterface
{
    /**
     * @param \Nebula\Theme\Model\Product\FormTabs\ModuleTabs $moduleTabs
     */
    public function __construct(private readonly Tabs $moduleTabs)
    {
    }

    /**
     * @return \Nebula\Theme\Model\Product\FormTabs\ModuleTab[]
     */
    public function getTabs(): array
    {
        return array_values(array_filter(
            $this->moduleTabs->tabs(),
            static fn (ModuleTab $tab): bool => $tab->fields !== []
        ));
    }

    /**
     * @return array<string, string> Hidden input value by name.
     */
    public function getCarried(): array
    {
        return $this->moduleTabs->carried();
    }
}
