<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\Catalog\Helper\Image;
use Magento\Catalog\Helper\ImageFactory;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Gallery\DefaultValueProcessor;
use Magento\Catalog\Model\Product\Media\Config as MediaConfig;
use Nebula\Theme\Model\ProductImageFormats;
use Nebula\Theme\ViewModel\MediaGallery;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Every image's `use_default` has one shape at every scope (#475).
 *
 * It was `null` at "All Store Views" and an object at a store view, so any binding on
 * `img.use_default?.x` read `undefined` at store 0, which Alpine turns into a present boolean
 * attribute (#472).
 */
class MediaGalleryUseDefaultTest extends TestCase
{
    private const IMAGE = ['value_id' => '84', 'file' => '/m/a.jpg', 'label' => 'A', 'position' => 1, 'disabled' => 0];

    /**
     * @param array<int, array<string, mixed>> $processed What core's default value processor reports at a store view.
     * @return MediaGallery
     */
    private function viewModel(array $processed = []): MediaGallery
    {
        $images = $this->createStub(ImageFactory::class);
        $images->method('create')->willThrowException(new RuntimeException('no image helper in a unit test'));
        $processor = $this->createStub(DefaultValueProcessor::class);
        $processor->method('process')->willReturn(['images' => $processed]);

        $media = $this->createStub(MediaConfig::class);
        $media->method('getMediaUrl')->willReturnArgument(0);

        return new MediaGallery(
            $media,
            $images,
            $this->createStub(ProductImageFormats::class),
            $processor
        );
    }

    /**
     * @param int $storeId The scope the product is loaded at.
     * @return Product
     */
    private function product(int $storeId): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getStoreId')->willReturn($storeId);

        return $product;
    }

    public function testDefaultScopeEmitsTheSameShapeWithNothingInherited(): void
    {
        $data = $this->viewModel()->buildImagesData($this->product(0), [self::IMAGE]);

        self::assertSame(['inheritable' => false, 'label' => false, 'disabled' => false], $data[0]['use_default']);
    }

    public function testStoreViewCarriesWhichValuesStillFollowTheDefault(): void
    {
        $processed = [self::IMAGE + ['label_use_default' => 0, 'disabled_use_default' => 1]];
        $data = $this->viewModel($processed)->buildImagesData($this->product(1), [self::IMAGE]);

        self::assertSame(['inheritable' => true, 'label' => false, 'disabled' => true], $data[0]['use_default']);
    }

    public function testBothScopesShareTheKeys(): void
    {
        $default = $this->viewModel()->buildImagesData($this->product(0), [self::IMAGE])[0]['use_default'];
        $storeView = $this->viewModel([self::IMAGE])->buildImagesData($this->product(1), [self::IMAGE])[0]['use_default'];

        self::assertSame(array_keys($default), array_keys($storeView));
    }

    public function testEveryImageCarriesItsFullSizeUrl(): void
    {
        $media = $this->createStub(MediaConfig::class);
        $media->method('getMediaUrl')->willReturnCallback(static fn (string $file): string => 'full' . $file);
        $helper = $this->createStub(Image::class);
        foreach (['init', 'setImageFile', 'resize'] as $method) {
            $helper->method($method)->willReturnSelf();
        }
        $helper->method('getUrl')->willReturn('thumbnail');
        $images = $this->createStub(ImageFactory::class);
        $images->method('create')->willReturn($helper);
        $viewModel = new MediaGallery(
            $media,
            $images,
            $this->createStub(ProductImageFormats::class),
            $this->createStub(DefaultValueProcessor::class)
        );

        $data = $viewModel->buildImagesData($this->product(0), [self::IMAGE]);

        self::assertSame(['thumbnail', 'full/m/a.jpg'], [$data[0]['url'], $data[0]['source_url']]);
    }
}
