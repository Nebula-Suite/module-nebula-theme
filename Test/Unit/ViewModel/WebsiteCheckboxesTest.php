<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Api\WebsiteRepositoryInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Theme\Model\Product\RefusedNewProduct;
use Nebula\Theme\ViewModel\WebsiteCheckboxes;
use PHPUnit\Framework\TestCase;

/**
 * Which websites a product opens with ticked, against core's `Websites` modifier.
 */
class WebsiteCheckboxesTest extends TestCase
{
    /**
     * Core ticks the default website on a new product. Nebula ticked none, so a product made in Nebula on a
     * shop not in single-store mode was saved in no website and reached no storefront.
     */
    public function testANewProductOpensInTheDefaultWebsite(): void
    {
        self::assertSame([1], $this->viewModel([1, 2], 1)->getCheckedWebsiteIds($this->product(null, [])));
    }

    public function testANewProductWithNoEntityYetOpensInTheDefaultWebsite(): void
    {
        self::assertSame([2], $this->viewModel([1, 2], 2)->getCheckedWebsiteIds(null));
    }

    /** `setDefaultWebsiteIdIfNoneAreSelected()`: the only website, when the default is not among them. */
    public function testWithOneWebsiteThatIsNotTheDefaultThatOneIsTicked(): void
    {
        self::assertSame([3], $this->viewModel([3], 1)->getCheckedWebsiteIds($this->product(null, [])));
    }

    public function testASavedProductOpensInItsOwnWebsitesOnly(): void
    {
        self::assertSame([2], $this->viewModel([1, 2], 1)->getCheckedWebsiteIds($this->product(42, [2])));
        self::assertSame([], $this->viewModel([1, 2], 1)->getCheckedWebsiteIds($this->product(42, [])));
    }

    /** After a refused save the default website must not tick itself again. */
    public function testAProductBackFromARefusedSaveKeepsWhatWasTicked(): void
    {
        $viewModel = $this->viewModel([1, 2], 1);

        self::assertSame([2], $viewModel->getCheckedWebsiteIds($this->product(null, [2], true)));
        self::assertSame([], $viewModel->getCheckedWebsiteIds($this->product(null, [], true)));
    }

    /**
     * @param list<int> $websiteIds
     */
    private function viewModel(array $websiteIds, int $defaultId): WebsiteCheckboxes
    {
        $websites = array_map(function (int $id): WebsiteInterface {
            $website = $this->createStub(WebsiteInterface::class);
            $website->method('getId')->willReturn($id);
            return $website;
        }, $websiteIds);

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getWebsites')->willReturn($websites);

        $default = $this->createStub(WebsiteInterface::class);
        $default->method('getId')->willReturn($defaultId);
        $repository = $this->createStub(WebsiteRepositoryInterface::class);
        $repository->method('getDefault')->willReturn($default);

        return new WebsiteCheckboxes($storeManager, $repository);
    }

    /**
     * @param list<int> $websiteIds
     */
    private function product(?int $id, array $websiteIds, bool $refused = false): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn($id);
        $product->method('getWebsiteIds')->willReturn($websiteIds);
        $product->method('getData')->willReturnMap([[RefusedNewProduct::FLAG, null, $refused ?: null]]);

        return $product;
    }
}
