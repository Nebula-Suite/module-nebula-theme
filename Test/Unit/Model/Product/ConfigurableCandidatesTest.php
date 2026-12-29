<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\Collection as AttributeCollection;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as AttributeCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\Collection as ProductCollection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Nebula\Theme\Model\Product\ConfigurableCandidates;
use Nebula\Theme\ViewModel\ProductThumbnailResolver;
use PHPUnit\Framework\TestCase;

/**
 * The candidates search names attributes by id from the request, so the codes it filters on are
 * derived here, and an id a configurable cannot use makes the whole search answer nothing rather
 * than quietly searching on fewer attributes.
 */
class ConfigurableCandidatesTest extends TestCase
{
    private bool $productsQueried = false;

    public function testAnAttributeAConfigurableCannotUseAnswersNothing(): void
    {
        $candidates = $this->candidates([$this->attribute(93, 'color', true), $this->attribute(500, 'sku_like', false)], []);

        self::assertSame([], $candidates->search([93, 500], '', []));
        self::assertFalse($this->productsQueried, 'No product query runs for a refused request.');
    }

    public function testNoAttributesAnswerNothing(): void
    {
        self::assertSame([], $this->candidates([], [])->search([], 'hoodie', []));
        self::assertFalse($this->productsQueried);
    }

    public function testRowsCarryTheValuesForTheRequestedAttributes(): void
    {
        $data = ['id' => 205, 'sku' => 'MH01-M-Black-old', 'name' => 'Old', 'price' => '50.345600', 'qty' => '3.0000',
            'weight' => null, 'status' => 2, 'color' => 49, 'size' => 168];
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn($data['id']);
        $product->method('getSku')->willReturn($data['sku']);
        $product->method('getName')->willReturn($data['name']);
        $product->method('getData')->willReturnCallback(static fn (string $key = '') => $data[$key] ?? null);

        $rows = $this->candidates(
            [$this->attribute(93, 'color', true), $this->attribute(144, 'size', true)],
            [$product]
        )->search([93, 144], 'old', [68]);

        self::assertTrue($this->productsQueried);
        self::assertSame(['93' => '49', '144' => '168'], $rows[0]['values']);
        self::assertSame('50.3456', $rows[0]['price']);
        self::assertSame('3', $rows[0]['qty']);
        self::assertSame('', $rows[0]['weight']);
        self::assertSame(2, $rows[0]['status']);
    }

    /**
     * @param list<Attribute> $attributes
     * @param list<Product> $products
     * @return ConfigurableCandidates
     */
    private function candidates(array $attributes, array $products): ConfigurableCandidates
    {
        $attributeCollection = $this->createStub(AttributeCollection::class);
        $attributeCollection->method('addFieldToFilter')->willReturnSelf();
        $attributeCollection->method('getIterator')->willReturn(new \ArrayIterator($attributes));
        $attributeFactory = $this->createStub(AttributeCollectionFactory::class);
        $attributeFactory->method('create')->willReturn($attributeCollection);

        $productCollection = $this->createStub(ProductCollection::class);
        foreach (['addAttributeToSelect', 'addAttributeToFilter', 'joinField', 'setPageSize', 'setCurPage'] as $method) {
            $productCollection->method($method)->willReturnSelf();
        }
        $productCollection->method('getIterator')->willReturn(new \ArrayIterator($products));
        $productFactory = $this->createStub(ProductCollectionFactory::class);
        $productFactory->method('create')->willReturnCallback(function () use ($productCollection) {
            $this->productsQueried = true;
            return $productCollection;
        });

        $type = $this->createStub(Configurable::class);
        $type->method('canUseAttribute')->willReturnCallback(static fn (Attribute $a): bool => (bool) $a->getData('usable'));

        return new ConfigurableCandidates($productFactory, $attributeFactory, $type, $this->createStub(ProductThumbnailResolver::class));
    }

    private function attribute(int $id, string $code, bool $usable): Attribute
    {
        $attribute = $this->createStub(Attribute::class);
        $attribute->method('getId')->willReturn($id);
        $attribute->method('getAttributeCode')->willReturn($code);
        $attribute->method('getData')->willReturnCallback(static fn (string $key = '') => $key === 'usable' ? $usable : null);

        return $attribute;
    }
}
