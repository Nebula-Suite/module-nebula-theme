<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\DataProvider;

use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\SalesRule\Model\ResourceModel\Rule as RuleResource;
use Magento\SalesRule\Model\RuleFactory;
use Nebula\Theme\Model\DataProvider\SalesRuleProvider;
use PHPUnit\Framework\TestCase;

/**
 * A refused cart rule save keeps what the merchant typed: core's Save controller parks the posted
 * values in the DataPersistor under `sale_rule` and the form provider must hand them back once.
 */
class SalesRuleProviderTest extends TestCase
{
    private function provider(
        DataPersistorInterface $dataPersistor,
        ?RuleFactory $factory = null,
        bool $withConnection = false
    ): SalesRuleProvider {
        $resource = $this->createStub(RuleResource::class);
        if ($withConnection) {
            $select = $this->createStub(Select::class);
            $select->method('from')->willReturnSelf();
            $select->method('where')->willReturnSelf();
            $connection = $this->createStub(AdapterInterface::class);
            $connection->method('select')->willReturn($select);
            $connection->method('fetchRow')->willReturn(['conditions_serialized' => '', 'actions_serialized' => '']);
            $connection->method('fetchAll')->willReturn([]);
            $resource->method('getConnection')->willReturn($connection);
            $resource->method('getMainTable')->willReturn('salesrule');
            $resource->method('getTable')->willReturn('salesrule_label');
        }

        return new SalesRuleProvider(
            $factory ?? $this->createStub(RuleFactory::class),
            $resource,
            $dataPersistor
        );
    }

    public function testANewRuleGetsTheInputOfTheRefusedSaveBackAndTheKeyIsCleared(): void
    {
        $input = ['name' => 'Spring', 'coupon_code' => 'TAKEN', 'discount_amount' => '10'];
        $dataPersistor = $this->createMock(DataPersistorInterface::class);
        $dataPersistor->method('get')->with('sale_rule')->willReturn($input);
        $dataPersistor->expects($this->once())->method('clear')->with('sale_rule');

        $this->assertSame($input, $this->provider($dataPersistor)->getData([]));
    }

    public function testANewRuleWithNothingPersistedStaysEmpty(): void
    {
        $dataPersistor = $this->createStub(DataPersistorInterface::class);
        $dataPersistor->method('get')->willReturn(null);

        $this->assertSame([], $this->provider($dataPersistor)->getData([], ['entityId' => null]));
    }

    public function testAnUnknownRuleClearsTheKeyAndStaysEmpty(): void
    {
        $dataPersistor = $this->createMock(DataPersistorInterface::class);
        $dataPersistor->expects($this->once())->method('clear')->with('sale_rule');

        $this->assertSame([], $this->provider($dataPersistor, $this->factoryFor(null))->getData([], ['entityId' => 5]));
    }

    public function testAnExistingRuleGetsItsOwnRefusedInputOverTheStoredDataAndTheKeyIsCleared(): void
    {
        $dataPersistor = $this->createMock(DataPersistorInterface::class);
        $dataPersistor->method('get')->with('sale_rule')->willReturn(['rule_id' => '5', 'name' => 'Typed']);
        $dataPersistor->expects($this->once())->method('clear')->with('sale_rule');

        $data = $this->provider($dataPersistor, $this->factoryFor(5), true)->getData([], ['entityId' => 5]);

        $this->assertSame('Typed', $data['name']);
        $this->assertEquals(5, $data['rule_id']);
    }

    public function testAnExistingRuleClearsInputParkedForAnotherRuleWithoutUsingIt(): void
    {
        $dataPersistor = $this->createMock(DataPersistorInterface::class);
        $dataPersistor->method('get')->with('sale_rule')->willReturn(['rule_id' => '9', 'name' => 'Other']);
        $dataPersistor->expects($this->once())->method('clear')->with('sale_rule');

        $data = $this->provider($dataPersistor, $this->factoryFor(5), true)->getData([], ['entityId' => 5]);

        $this->assertNull($data['name']);
    }

    private function factoryFor(?int $ruleId): RuleFactory
    {
        $rule = new class ($ruleId) {
            public function __construct(private readonly ?int $ruleId)
            {
            }

            public function load(int $id): self
            {
                return $this;
            }

            public function getId(): ?int
            {
                return $this->ruleId;
            }

            public function getRuleId(): ?int
            {
                return $this->ruleId;
            }

            /**
             * @param string $name
             * @param array<int, mixed> $arguments
             */
            public function __call(string $name, array $arguments): mixed
            {
                return null;
            }
        };
        $factory = $this->createStub(RuleFactory::class);
        $factory->method('create')->willReturn($rule);

        return $factory;
    }
}
