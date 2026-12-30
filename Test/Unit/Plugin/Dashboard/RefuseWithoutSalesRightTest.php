<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Plugin\Dashboard;

use Magento\Backend\Controller\Adminhtml\Dashboard\AjaxBlock;
use Magento\Backend\Controller\Adminhtml\Dashboard\Chart\Amounts;
use Magento\Backend\Controller\Adminhtml\Dashboard\Chart\Orders;
use Magento\Backend\Controller\Adminhtml\Dashboard\CustomersMost;
use Magento\Backend\Controller\Adminhtml\Dashboard\CustomersNewest;
use Magento\Backend\Controller\Adminhtml\Dashboard\ProductsViewed;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Nebula\Theme\Plugin\Dashboard\RefuseWithoutSalesRight;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RefuseWithoutSalesRightTest extends TestCase
{
    public function testRefusesWithoutRunningTheController(): void
    {
        $json = $this->createMock(Json::class);
        $json->expects(self::once())->method('setHttpResponseCode')->with(403)->willReturnSelf();
        $json->expects(self::once())->method('setData')->with([])->willReturnSelf();
        $jsonFactory = $this->createStub(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);

        $result = $this->plugin(false, $jsonFactory)->aroundExecute(
            $this->createStub(Orders::class),
            static fn (): ResultInterface => self::fail('The figures were computed.')
        );

        self::assertSame($json, $result);
    }

    public function testLeavesARoleWithTheSalesRightAlone(): void
    {
        $figures = $this->createStub(ResultInterface::class);

        $result = $this->plugin(true, $this->createStub(JsonFactory::class))->aroundExecute(
            $this->createStub(Orders::class),
            static fn (): ResultInterface => $figures
        );

        self::assertSame($figures, $result);
    }

    /**
     * @return array<string, array{class-string}>
     */
    public static function figureAddresses(): array
    {
        return [
            'orders chart' => [Orders::class],
            'amounts chart' => [Amounts::class],
            'totals' => [AjaxBlock::class],
            'most viewed products' => [ProductsViewed::class],
            'new customers' => [CustomersNewest::class],
            'top customers' => [CustomersMost::class],
        ];
    }

    /**
     * @param class-string $controller
     */
    #[DataProvider('figureAddresses')]
    public function testIsWiredToEveryFigureAddress(string $controller): void
    {
        $di = simplexml_load_file(__DIR__ . '/../../../../etc/adminhtml/di.xml');
        self::assertNotFalse($di);
        $guarded = [];
        foreach ($di->xpath('//type[plugin[@type="' . RefuseWithoutSalesRight::class . '"]]') ?: [] as $type) {
            $guarded[] = (string) $type['name'];
        }

        // A plugin on a class also runs for its subclasses.
        self::assertNotEmpty(array_filter($guarded, static fn (string $class): bool => is_a($controller, $class, true)));
    }

    private function plugin(bool $allowed, JsonFactory $jsonFactory): RefuseWithoutSalesRight
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnMap([['Magento_Sales::sales', null, $allowed]]);

        return new RefuseWithoutSalesRight($authorization, $jsonFactory);
    }
}
