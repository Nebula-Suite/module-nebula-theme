<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Module\Manager as ModuleManager;
use Nebula\Component\Model\Event\DefinitionResolveEvent;
use Nebula\Theme\Observer\DropFreeShippingWithoutOfflineShipping;
use PHPUnit\Framework\TestCase;

class DropFreeShippingWithoutOfflineShippingTest extends TestCase
{
    private const DEFINITION = [
        'fieldsets' => ['actions' => ['fields' => ['simple_action' => [], 'simple_free_shipping' => []]]],
    ];

    public function testKeepsFieldWhenModuleIsEnabled(): void
    {
        $event = $this->resolve(true, 'form', 'sales_rule_edit');

        $this->assertArrayHasKey('simple_free_shipping', $event->getDefinition()['fieldsets']['actions']['fields']);
    }

    public function testDropsFieldWhenModuleIsDisabled(): void
    {
        $event = $this->resolve(false, 'form', 'sales_rule_edit');

        $fields = $event->getDefinition()['fieldsets']['actions']['fields'];
        $this->assertArrayNotHasKey('simple_free_shipping', $fields);
        $this->assertArrayHasKey('simple_action', $fields);
    }

    public function testLeavesOtherFormsAlone(): void
    {
        $event = $this->resolve(false, 'form', 'customer_edit');

        $this->assertSame(self::DEFINITION, $event->getDefinition());
    }

    private function resolve(bool $enabled, string $type, string $id): DefinitionResolveEvent
    {
        $manager = $this->createStub(ModuleManager::class);
        $manager->method('isEnabled')->willReturn($enabled);
        $event = new DefinitionResolveEvent($type, $id, self::DEFINITION);

        (new DropFreeShippingWithoutOfflineShipping($manager))->execute(new Observer(['event' => $event]));

        return $event;
    }
}
