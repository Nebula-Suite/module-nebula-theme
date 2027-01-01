<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\Catalog\Model\Product;
use Nebula\Theme\Model\Product\RefusedNewProduct;
use Nebula\Theme\ViewModel\ProductThumbnailResolver;
use Nebula\Theme\ViewModel\RelatedProducts;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The linked products a new product opens with after a refused save.
 */
class RelatedProductsRefusedTest extends TestCase
{
    public function testTheTypedLinksShowInTheirOrder(): void
    {
        $viewModel = new RelatedProducts($this->createStub(ProductThumbnailResolver::class), new NullLogger());
        $entity = $this->entity(['related' => [$this->linked(6), $this->linked(5)]]);

        self::assertSame([6, 5], array_column($viewModel->getLinkedProducts($entity, 'related'), 'id'));
        self::assertSame([], $viewModel->getLinkedProducts($entity, 'upsell'));
    }

    /**
     * @param array<string, list<Product>> $links
     */
    private function entity(array $links): Product
    {
        $entity = $this->createStub(Product::class);
        $entity->method('getData')->willReturnMap([
            [RefusedNewProduct::FLAG, null, true],
            [RefusedNewProduct::LINKS, null, $links],
        ]);

        return $entity;
    }

    private function linked(int $id): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn($id);

        return $product;
    }
}
