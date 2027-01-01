<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Plugin\Catalog;

use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Registry;
use Nebula\Theme\Model\Product\RefusedNewProduct;
use Nebula\Theme\Plugin\Catalog\SettleRefusedProductInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SettleRefusedProductInputTest extends TestCase
{
    /**
     * @param array<string, mixed> $posted
     */
    #[DataProvider('saves')]
    public function testItAsksForThePicturesAgainOnlyWhenTheyAreLost(array $posted, bool $loses, int $notices): void
    {
        $request = $this->createStub(Http::class);
        $request->method('getPostValue')->willReturn($posted);
        $save = $this->createStub(Save::class);
        $save->method('getRequest')->willReturn($request);
        $refused = $this->createStub(RefusedNewProduct::class);
        $refused->method('losesPictures')->willReturn($loses);
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects(self::exactly($notices))->method('addNoticeMessage');

        $plugin = new SettleRefusedProductInput($refused, $messages, $this->createStub(Registry::class));

        self::assertSame('redirect', $plugin->afterExecute($save, 'redirect'));
    }

    public function testInputOfASavedProductIsForgottenBeforeThePicturesAreCompared(): void
    {
        $request = $this->createStub(Http::class);
        $request->method('getPostValue')->willReturn(['media_gallery' => ['images' => ['n0' => ['file' => 'a.jpg.tmp']]]]);
        $save = $this->createStub(Save::class);
        $save->method('getRequest')->willReturn($request);
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn('12');
        $registry = $this->createStub(Registry::class);
        $registry->method('registry')->willReturn($product);
        $calls = [];
        $refused = $this->createStub(RefusedNewProduct::class);
        $refused->method('forgetIfSaved')->willReturnCallback(function (int $id) use (&$calls): void {
            $calls[] = 'forget ' . $id;
        });
        $refused->method('losesPictures')->willReturnCallback(function () use (&$calls): bool {
            $calls[] = 'compare';

            return false;
        });

        (new SettleRefusedProductInput($refused, $this->createStub(ManagerInterface::class), $registry))
            ->afterExecute($save, 'redirect');

        self::assertSame(['forget 12', 'compare'], $calls);
    }

    /**
     * @return array<string, array{array<string, mixed>, bool, int}>
     */
    public static function saves(): array
    {
        $pictures = ['media_gallery' => ['images' => ['n0' => ['file' => '/a/l/alpha.jpg.tmp']]]];

        return [
            'pictures lost' => [$pictures, true, 1],
            'pictures kept' => [$pictures, false, 0],
            'no pictures posted' => [['name' => 'Typed'], true, 0],
        ];
    }
}
