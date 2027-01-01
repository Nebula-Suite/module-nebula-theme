<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\InventoryApi\Api\Data\SourceInterface;
use Magento\InventoryApi\Api\SourceRepositoryInterface;
use Magento\InventoryCatalogAdminUi\Model\GetSourceItemsDataBySku;
use Magento\InventoryCatalogApi\Api\DefaultSourceProviderInterface;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;
use Magento\InventoryConfigurationApi\Model\IsSourceItemManagementAllowedForProductTypeInterface;
use Magento\InventoryLowQuantityNotification\Model\ResourceModel\SourceItemConfiguration\GetData;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Theme\Model\Product\SourceItemRows;
use Nebula\Theme\ViewModel\StockFields;
use PHPUnit\Framework\TestCase;

/**
 * Where the stock section shows a quantity per source instead of one quantity (#390).
 *
 * With more than one source, a single quantity field was posted and then lost: the save guard refills the stored
 * source rows whenever `sources` is absent, as it must, so nothing the merchant typed could reach storage.
 */
class StockFieldsSourceRowsTest extends TestCase
{
    private function viewModel(bool $singleSource, bool $msiEnabled = true): StockFields
    {
        $managed = $this->createStub(IsSourceItemManagementAllowedForProductTypeInterface::class);
        $managed->method('execute')->willReturnCallback(
            static fn (string $type) => in_array($type, ['simple', 'virtual', 'downloadable'], true)
        );
        $mode = $this->createStub(IsSingleSourceModeInterface::class);
        $mode->method('execute')->willReturn($singleSource);
        $stored = $this->createStub(GetSourceItemsDataBySku::class);
        $stored->method('execute')->willReturn([
            ['source_code' => 'default', 'quantity' => 10, 'status' => 1, 'name' => 'Default Source'],
            ['source_code' => 'wh2', 'quantity' => 5, 'status' => 0, 'name' => 'Warehouse 2'],
        ]);
        $notify = $this->createStub(GetData::class);
        $notify->method('execute')->willReturnCallback(
            static fn (string $source) => $source === 'wh2' ? ['notify_stock_qty' => 3] : null
        );
        $defaultSource = $this->createStub(DefaultSourceProviderInterface::class);
        $defaultSource->method('getCode')->willReturn('default');
        $source = $this->createStub(SourceInterface::class);
        $source->method('getName')->willReturn('Default Source');
        $source->method('isEnabled')->willReturn(true);
        $sources = $this->createStub(SourceRepositoryInterface::class);
        $sources->method('get')->willReturn($source);

        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnMap([
            [IsSourceItemManagementAllowedForProductTypeInterface::class, $managed],
            [IsSingleSourceModeInterface::class, $mode],
            [GetSourceItemsDataBySku::class, $stored],
            [GetData::class, $notify],
            [DefaultSourceProviderInterface::class, $defaultSource],
            [SourceRepositoryInterface::class, $sources],
        ]);
        $modules = $this->createStub(ModuleManager::class);
        $modules->method('isEnabled')->willReturn($msiEnabled);
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn(1);

        return new StockFields(
            $this->createStub(StockRegistryInterface::class),
            $config,
            new SourceItemRows($modules, $objectManager, $config),
            $this->createStub(FieldAclGuard::class)
        );
    }

    public function testOneSourceKeepsTheSingleQuantity(): void
    {
        self::assertNull($this->viewModel(true)->getSourceRows('simple', 'SKU-1'));
    }

    public function testWithoutMsiTheSingleQuantityStays(): void
    {
        self::assertNull($this->viewModel(false, false)->getSourceRows('simple', 'SKU-1'));
    }

    public function testATypeWithoutStockOfItsOwnKeepsTheSingleStatus(): void
    {
        self::assertNull($this->viewModel(false)->getSourceRows('configurable', 'SKU-1'));
    }

    public function testTwoSourcesShowEachStoredRow(): void
    {
        $rows = $this->viewModel(false)->getSourceRows('downloadable', 'SKU-1');

        self::assertSame(['default', 'wh2'], array_column($rows, 'source_code'));
        self::assertSame([10, 5], array_column($rows, 'quantity'));
        self::assertSame([1, 0], array_column($rows, 'status'));
        self::assertSame(['1', '0'], array_column($rows, 'notify_stock_qty_use_default'));
        self::assertSame(3, $rows[1]['notify_stock_qty']);
    }

    public function testANewProductStartsOnTheDefaultSource(): void
    {
        $rows = $this->viewModel(false)->getSourceRows('simple', null);

        self::assertCount(1, $rows);
        self::assertSame('default', $rows[0]['source_code']);
        self::assertSame(0, $rows[0]['quantity']);
        self::assertSame(1, $rows[0]['status']);
        self::assertSame('1', $rows[0]['notify_stock_qty_use_default']);
    }

    public function testARowBackFromARefusedSaveShowsTheNameOfItsSource(): void
    {
        $sourceRows = $this->createStub(SourceItemRows::class);
        $sourceRows->method('selectableSources')->willReturn([['code' => 'wh2', 'name' => 'Warehouse 2']]);
        $viewModel = new StockFields(
            $this->createStub(StockRegistryInterface::class),
            $this->createStub(ScopeConfigInterface::class),
            $sourceRows,
            $this->createStub(FieldAclGuard::class)
        );

        $assigned = $viewModel->getSourcePanelConfig([['source_code' => 'wh2'], ['source_code' => 'gone']])['assigned'];

        self::assertSame(['Warehouse 2', 'gone'], array_column($assigned, 'name'));
    }
}
