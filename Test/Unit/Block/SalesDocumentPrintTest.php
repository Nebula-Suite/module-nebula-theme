<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Block;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager as UnitObjectManagerHelper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Api\CreditmemoRepositoryInterface;
use Magento\Sales\Api\InvoiceRepositoryInterface;
use Magento\Sales\Api\ShipmentRepositoryInterface;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Shipment;
use Nebula\Theme\Block\CreditmemoView;
use Nebula\Theme\Block\InvoiceView;
use Nebula\Theme\Block\ShipmentView;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Print on the document pages asks for the right that core's print controller requires.
 */
class SalesDocumentPrintTest extends TestCase
{
    /**
     * @param class-string $blockClass
     * @param class-string $repositoryClass
     * @param class-string $documentClass
     * @param string[] $rights
     */
    private function block(
        string $blockClass,
        string $repositoryClass,
        string $repositoryArgument,
        string $documentClass,
        array $rights,
        bool $exists = true
    ): InvoiceView|ShipmentView|CreditmemoView {
        $repository = $this->createStub($repositoryClass);
        if ($exists) {
            $repository->method('get')->willReturn(
                $this->createConfiguredStub($documentClass, ['getEntityId' => 7])
            );
        } else {
            $repository->method('get')->willThrowException(new NoSuchEntityException());
        }

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturn('7');
        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string => $route . '?' . http_build_query($params)
        );
        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);
        $context->method('getUrlBuilder')->willReturn($urlBuilder);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => in_array($resource, $rights, true)
        );

        return (new UnitObjectManagerHelper($this))->getObject($blockClass, [
            'context' => $context,
            $repositoryArgument => $repository,
            'authorization' => $authorization,
        ]);
    }

    /**
     * @param class-string $blockClass
     * @param class-string $repositoryClass
     * @param class-string $documentClass
     */
    #[DataProvider('documents')]
    public function testPrint(
        string $blockClass,
        string $repositoryClass,
        string $repositoryArgument,
        string $documentClass,
        string $right,
        string $url
    ): void {
        $arguments = [$blockClass, $repositoryClass, $repositoryArgument, $documentClass];

        $allowed = $this->block(...[...$arguments, [$right]]);
        $this->assertTrue($allowed->canPrint());
        $this->assertSame($url, $allowed->getPrintUrl());
        $this->assertFalse($this->block(...[...$arguments, ['Magento_Sales::emails']])->canPrint());
        $this->assertFalse($this->block(...[...$arguments, [$right], false])->canPrint());
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function documents(): array
    {
        return [
            'invoice' => [
                InvoiceView::class,
                InvoiceRepositoryInterface::class,
                'invoiceRepository',
                Invoice::class,
                'Magento_Sales::sales_invoice',
                'sales/invoice/print?invoice_id=7',
            ],
            'shipment' => [
                ShipmentView::class,
                ShipmentRepositoryInterface::class,
                'shipmentRepository',
                Shipment::class,
                'Magento_Sales::shipment',
                'sales/shipment/print?shipment_id=7',
            ],
            'credit memo' => [
                CreditmemoView::class,
                CreditmemoRepositoryInterface::class,
                'creditmemoRepository',
                Creditmemo::class,
                'Magento_Sales::sales_creditmemo',
                'sales/creditmemo/print?creditmemo_id=7',
            ],
        ];
    }
}
