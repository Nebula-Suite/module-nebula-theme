<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Block;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager as UnitObjectManagerHelper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Api\InvoiceRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Payment;
use Nebula\Theme\Block\InvoiceView;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The invoice buttons follow the conditions of core's Block\Adminhtml\Order\Invoice\View. Core's capture,
 * cancel and void controllers also require Magento_Sales::invoice, which core's buttons do not check.
 */
class InvoiceViewActionsTest extends TestCase
{
    private const CAPTURE = 'Magento_Sales::capture';
    private const CANCEL = 'Magento_Sales::cancel';
    private const INVOICE = 'Magento_Sales::invoice';
    private const CREDITMEMO = 'Magento_Sales::creditmemo';

    /**
     * @param string[] $rights
     * @param array<string, mixed> $invoiceReturns
     * @param array<string, mixed> $orderReturns
     * @param array<string, mixed> $paymentReturns
     */
    private function block(
        array $rights,
        array $invoiceReturns = [],
        array $orderReturns = [],
        array $paymentReturns = []
    ): InvoiceView {
        $payment = $this->createConfiguredStub(Payment::class, $paymentReturns);
        $order = $this->createConfiguredStub(Order::class, $orderReturns + ['getPayment' => $payment]);
        $invoice = $this->createConfiguredStub(Invoice::class, $invoiceReturns + [
            'getOrder' => $order,
            'getOrderId' => 5,
            'getEntityId' => 7,
        ]);

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturn('7');
        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string => $route . '?' . http_build_query($params)
        );
        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);
        $context->method('getUrlBuilder')->willReturn($urlBuilder);

        $repository = $this->createStub(InvoiceRepositoryInterface::class);
        $repository->method('get')->willReturn($invoice);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => in_array($resource, $rights, true)
        );

        return (new UnitObjectManagerHelper($this))->getObject(InvoiceView::class, [
            'context' => $context,
            'invoiceRepository' => $repository,
            'authorization' => $authorization,
        ]);
    }

    /**
     * @param string[] $rights
     * @param array<string, bool> $invoice
     * @param array<string, bool> $order
     */
    #[DataProvider('captureCases')]
    public function testCapture(bool $expected, array $rights, array $invoice, array $order = []): void
    {
        $this->assertSame($expected, $this->block($rights, $invoice, $order)->canCapture());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function captureCases(): array
    {
        $both = [self::CAPTURE, self::INVOICE];
        $open = ['canCapture' => true];

        return [
            'open invoice, both rights' => [true, $both, $open],
            'capture right only' => [false, [self::CAPTURE], $open],
            'invoice right only' => [false, [self::INVOICE], $open],
            'not capturable' => [false, $both, ['canCapture' => false]],
            'payment in review' => [false, $both, $open, ['canReviewPayment' => true]],
            'review update pending' => [false, $both, $open, ['canFetchPaymentReviewUpdate' => true]],
        ];
    }

    /**
     * @param string[] $rights
     * @param array<string, bool> $invoice
     * @param array<string, bool> $order
     */
    #[DataProvider('cancelCases')]
    public function testCancel(bool $expected, array $rights, array $invoice, array $order = []): void
    {
        $this->assertSame($expected, $this->block($rights, $invoice, $order)->canCancel());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function cancelCases(): array
    {
        $both = [self::CANCEL, self::INVOICE];
        $open = ['canCancel' => true];

        return [
            'open invoice, both rights' => [true, $both, $open],
            'cancel right only' => [false, [self::CANCEL], $open],
            'invoice right only' => [false, [self::INVOICE], $open],
            'not cancelable' => [false, $both, ['canCancel' => false]],
            'payment in review' => [false, $both, $open, ['canReviewPayment' => true]],
            'review update pending' => [false, $both, $open, ['canFetchPaymentReviewUpdate' => true]],
        ];
    }

    public function testVoidNeedsTheInvoiceRightAndAVoidableInvoice(): void
    {
        $this->assertTrue($this->block([self::INVOICE], ['canVoid' => true])->canVoid());
        $this->assertFalse($this->block([self::INVOICE], ['canVoid' => false])->canVoid());
        $this->assertFalse($this->block([self::CAPTURE, self::CANCEL], ['canVoid' => true])->canVoid());
    }

    /**
     * @param string[] $rights
     * @param array<string, mixed> $invoice
     * @param array<string, bool> $order
     * @param array<string, mixed> $payment
     */
    #[DataProvider('creditMemoCases')]
    public function testCreditMemo(bool $expected, array $rights, array $invoice, array $order, array $payment): void
    {
        $this->assertSame($expected, $this->block($rights, $invoice, $order, $payment)->canCreditMemo());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function creditMemoCases(): array
    {
        $rights = [self::CREDITMEMO];
        $order = ['canCreditmemo' => true];
        $partial = ['canRefundPartialPerInvoice' => true, 'getAmountPaid' => 10.0, 'getAmountRefunded' => 4.0];
        $whole = ['canRefund' => true];

        return [
            'partly refunded, partial refunds allowed' => [true, $rights, ['canRefund' => true], $order, $partial],
            'nothing left to refund' => [
                false, $rights, ['canRefund' => true], $order, ['getAmountRefunded' => 10.0] + $partial,
            ],
            'invoice not refundable' => [false, $rights, ['canRefund' => false], $order, $partial],
            'whole refunds only' => [true, $rights, ['getIsUsedForRefund' => 0], $order, $whole],
            'whole refund already used' => [false, $rights, ['getIsUsedForRefund' => 1], $order, $whole],
            'order not refundable' => [false, $rights, ['canRefund' => true], ['canCreditmemo' => false], $partial],
            'no right' => [false, [self::INVOICE], ['canRefund' => true], $order, $partial],
        ];
    }

    public function testActionsGoToCoreControllers(): void
    {
        $block = $this->block([]);

        $this->assertSame('sales/order_invoice/capture?invoice_id=7', $block->getCaptureUrl());
        $this->assertSame('sales/order_invoice/cancel?invoice_id=7', $block->getCancelUrl());
        $this->assertSame('sales/order_invoice/void?invoice_id=7', $block->getVoidUrl());
        $this->assertSame('sales/order_creditmemo/start?order_id=5&invoice_id=7', $block->getCreditMemoUrl());
    }
}
