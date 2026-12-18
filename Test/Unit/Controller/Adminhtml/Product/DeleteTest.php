<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Controller\Adminhtml\Product;

use Magento\Backend\App\Action\Context;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface;
use Nebula\Theme\Controller\Adminhtml\Product\Delete;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The edit form's Delete button posts the product id here. Core has no such route, so this action
 * must delete through the repository, only on POST, and land on the grid or back on the form.
 */
#[AllowMockObjectsWithoutExpectations]
class DeleteTest extends TestCase
{
    private ProductRepositoryInterface&MockObject $repository;
    private ManagerInterface&MockObject $messages;
    private Redirect&MockObject $redirect;
    private HttpRequest&MockObject $request;
    private LoggerInterface&MockObject $logger;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(ProductRepositoryInterface::class);
        $this->messages = $this->createMock(ManagerInterface::class);
        $this->redirect = $this->createMock(Redirect::class);
        $this->request = $this->createMock(HttpRequest::class);
        $this->logger = $this->createMock(LoggerInterface::class);
    }

    public function testItIsAPostOnlyActionBehindTheProductsResource(): void
    {
        self::assertInstanceOf(HttpPostActionInterface::class, $this->controller(5));
        self::assertSame('Magento_Catalog::products', Delete::ADMIN_RESOURCE);
    }

    public function testItDeletesTheProductAndReturnsToTheGrid(): void
    {
        $product = $this->createMock(ProductInterface::class);
        $this->repository->expects($this->once())->method('getById')->with(5, true)->willReturn($product);
        $this->repository->expects($this->once())->method('delete')->with($product);
        $this->messages->expects($this->once())->method('addSuccessMessage');
        $this->redirect->expects($this->once())->method('setPath')->with('catalog/product/index')->willReturnSelf();

        $this->controller(5)->execute();
    }

    public function testAMissingIdDeletesNothing(): void
    {
        $this->repository->expects($this->never())->method('getById');
        $this->repository->expects($this->never())->method('delete');
        $this->messages->expects($this->once())->method('addErrorMessage');
        $this->redirect->expects($this->once())->method('setPath')->with('catalog/product/index')->willReturnSelf();

        $this->controller(0)->execute();
    }

    public function testAProductThatIsGoneIsReportedWithoutDeleting(): void
    {
        $this->repository->method('getById')->willThrowException(new NoSuchEntityException());
        $this->repository->expects($this->never())->method('delete');
        $this->messages->expects($this->once())->method('addErrorMessage');
        $this->redirect->expects($this->once())->method('setPath')->with('catalog/product/index')->willReturnSelf();

        $this->controller(404)->execute();
    }

    public function testAFailedDeleteStaysOnTheFormAndIsLogged(): void
    {
        $this->repository->method('getById')->willReturn($this->createMock(ProductInterface::class));
        $this->repository->method('delete')->willThrowException(new \RuntimeException('locked'));
        $this->logger->expects($this->once())->method('error');
        $this->messages->expects($this->once())->method('addErrorMessage');
        $this->redirect->expects($this->once())->method('setPath')->with('catalog/product/edit', ['id' => 7])->willReturnSelf();

        $this->controller(7)->execute();
    }

    private function controller(int $id): Delete
    {
        $this->request->method('getParam')->with('id')->willReturn((string) $id);
        $redirectFactory = $this->createMock(RedirectFactory::class);
        $redirectFactory->method('create')->willReturn($this->redirect);

        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($this->request);
        $context->method('getMessageManager')->willReturn($this->messages);
        $context->method('getResultRedirectFactory')->willReturn($redirectFactory);

        return new Delete($context, $this->repository, $this->logger);
    }
}
