<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\Catalog\Helper\ImageFactory;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Gallery\DefaultValueProcessor;
use Magento\Catalog\Model\Product\Media\Config as MediaConfig;
use Nebula\Theme\Model\ProductImageFormats;
use Nebula\Theme\ViewModel\MediaGallery;
use PHPUnit\Framework\TestCase;

/**
 * The resizer writes a public copy of the file it is given, and the path of a refused picture is posted input.
 */
class MediaGalleryRefusedTest extends TestCase
{
    public function testAPictureBackFromARefusedSaveIsNotResized(): void
    {
        $resizer = $this->createMock(ImageFactory::class);
        $resizer->expects(self::never())->method('create');
        $media = $this->createStub(MediaConfig::class);
        $media->method('getMediaUrl')->willReturnCallback(static fn (string $file): string => 'media' . $file);

        $gallery = new MediaGallery(
            $media,
            $resizer,
            $this->createStub(ProductImageFormats::class),
            $this->createStub(DefaultValueProcessor::class)
        );
        $picture = ['value_id' => '7', 'file' => '/a/l/alpha.jpg', 'new_file' => '/a/l/alpha.jpg'];
        $data = $gallery->buildImagesData($this->createStub(Product::class), [$picture]);

        self::assertSame('media/a/l/alpha.jpg', $data[0]['url']);
        self::assertSame('/a/l/alpha.jpg', $data[0]['new_file']);
        self::assertSame('7', $data[0]['value_id']);
    }
}
