<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Model\Product;
use Magento\Downloadable\Api\DomainManagerInterface;
use Magento\Downloadable\Helper\File as DownloadableFile;
use Magento\Downloadable\Model\Link;
use Magento\Downloadable\Model\Product\Type as DownloadableType;
use Magento\Downloadable\Model\Sample;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;
use Magento\Directory\Model\Currency;
use Magento\Catalog\Model\Product\Type\Simple;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Theme\ViewModel\DownloadableLinks;
use PHPUnit\Framework\TestCase;

/**
 * The section posts back what it was given, so what it is given has to be what
 * is stored: a title verbatim, and a stored file even when the disk lost it.
 */
class DownloadableLinksTest extends TestCase
{
    /** @var array<string, bool> file path => present on disk */
    private array $disk = [];

    public function testTitleIsHandedOverRawNotEscaped(): void
    {
        $product = $this->product(0, [$this->link(['title' => 'Tips & Tricks <PDF>'])]);

        $links = $this->viewModel()->getLinks($product);

        self::assertSame('Tips & Tricks <PDF>', $links[0]['title']);
    }

    public function testStoredFileMissingFromDiskIsKeptAndFlagged(): void
    {
        $product = $this->product(0, [$this->link(['link_file' => '/a/b/gone.pdf'])]);

        $file = $this->viewModel()->getLinks($product)[0]['file'];

        self::assertIsArray($file);
        self::assertSame('/a/b/gone.pdf', $file['file'], 'Dropping it makes the next save fail with "Link file not provided".');
        self::assertSame('old', $file['status']);
        self::assertTrue($file['missing']);
        self::assertSame('', $file['url'], 'No preview link to a file that is not there.');
    }

    public function testStoredFileOnDiskGetsSizeAndPreview(): void
    {
        $this->disk['downloadable/files/links/a/b/guide.pdf'] = true;
        $product = $this->product(0, [$this->link(['link_file' => '/a/b/guide.pdf'])]);

        $file = $this->viewModel()->getLinks($product)[0]['file'];

        self::assertIsArray($file);
        self::assertFalse($file['missing']);
        self::assertSame(2048, $file['size']);
        self::assertStringContainsString('downloadable_product_edit/link', $file['url']);
    }

    public function testUrlLinkHasNoFileEntry(): void
    {
        $product = $this->product(0, [$this->link(['link_type' => 'url', 'link_url' => 'https://example.com/x.pdf'])]);

        $link = $this->viewModel()->getLinks($product)[0];

        self::assertNull($link['file']);
        self::assertSame('https://example.com/x.pdf', $link['link_url']);
    }

    public function testDefaultScopeCarriesNoUseDefaultFlags(): void
    {
        $product = $this->product(0, [$this->link([])]);

        $link = $this->viewModel()->getLinks($product)[0];

        self::assertArrayNotHasKey('use_default_title', $link);
        self::assertArrayNotHasKey('use_default_price', $link);
    }

    public function testStoreViewFlagsFollowTheStoreRows(): void
    {
        $product = $this->product(1, [
            $this->link(['store_title' => 'Anleitung', 'website_price' => null]),
            $this->link(['store_title' => null, 'website_price' => '4.00']),
        ]);

        $links = $this->viewModel()->getLinks($product);

        self::assertFalse($links[0]['use_default_title']);
        self::assertTrue($links[0]['use_default_price']);
        self::assertTrue($links[1]['use_default_title']);
        self::assertFalse($links[1]['use_default_price']);
    }

    public function testALinkPriceKeepsEverySignificantDigit(): void
    {
        $links = $this->viewModel()->getLinks($this->product(0, [
            $this->link(['price' => '12.345600']),
            $this->link(['price' => null]),
        ]));

        self::assertSame(['12.3456', '0.00'], array_column($links, 'price'));
    }

    public function testPriceIsFormattedWithTwoDecimalsAndStoredValuesPassThrough(): void
    {
        $product = $this->product(0, [$this->link([
            'price' => '12.500000',
            'number_of_downloads' => 3,
            'is_shareable' => 2,
            'sort_order' => 20,
        ])]);

        $link = $this->viewModel()->getLinks($product)[0];

        self::assertSame('12.50', $link['price']);
        self::assertSame(3, $link['number_of_downloads']);
        self::assertSame('2', $link['is_shareable']);
        self::assertSame(20, $link['sort_order']);
        self::assertSame('7', $link['link_id']);
    }

    public function testNewProductGetsConfigDefaultsAndNoRows(): void
    {
        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn(DownloadableType::TYPE_DOWNLOADABLE);
        $product->method('getId')->willReturn(null);
        $product->method('getStoreId')->willReturn(0);
        $product->method('getTypeInstance')->willReturn($this->createStub(DownloadableType::class));

        $config = $this->viewModel()->getConfig($product, 'fk');

        self::assertSame([], $config['links']);
        self::assertSame([], $config['samples']);
        self::assertSame('Links', $config['linksTitle']);
        self::assertSame('Samples', $config['samplesTitle']);
        self::assertTrue($config['linksPurchasedSeparately']);
        self::assertSame(['example.com'], $config['domains']);
    }

    public function testASimpleProductStartsSwitchedOffAndReportsItsWeight(): void
    {
        $type = $this->createStub(Simple::class);
        $type->method('hasWeight')->willReturn(true);
        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn('simple');
        $product->method('getId')->willReturn('5');
        $product->method('getStoreId')->willReturn(0);
        $product->method('getTypeInstance')->willReturn($type);

        $config = $this->viewModel()->getConfig($product, 'fk');

        self::assertFalse($config['isDownloadable']);
        self::assertTrue($config['hasWeight'], 'Core disables its switch while the product has weight.');
        self::assertSame([], $config['links']);
    }

    public function testTheSummaryRailStartsFromTheStoredProductPrice(): void
    {
        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn('virtual');
        $product->method('getId')->willReturn('5');
        $product->method('getStoreId')->willReturn(0);
        $product->method('getPrice')->willReturn('24.5000');
        $product->method('getTypeInstance')->willReturn($this->createStub(Simple::class));

        self::assertSame(24.5, $this->viewModel()->getConfig($product, 'fk')['basePrice']);
    }

    public function testADownloadableProductStartsSwitchedOn(): void
    {
        $config = $this->viewModel()->getConfig($this->product(0, []), 'fk');

        self::assertTrue($config['isDownloadable']);
    }

    public function testTheLinkPriceCarriesTheBaseCurrencyOfTheProductsStore(): void
    {
        $config = $this->viewModel()->getConfig($this->product(2, []), 'fk');

        self::assertSame('£', $config['currencySymbol'], 'Core uses the base currency of the store being edited.');
    }

    public function testSampleRowsCarryTheirOwnId(): void
    {
        $sample = $this->createStub(Sample::class);
        $sample->method('getId')->willReturn('31');
        $sample->method('getTitle')->willReturn('Chapter 1');
        $sample->method('getSampleType')->willReturn('url');
        $sample->method('getSampleUrl')->willReturn('https://example.com/c1.pdf');
        $sample->method('getSampleFile')->willReturn(null);
        $sample->method('getSortOrder')->willReturn(0);

        $product = $this->product(0, [], [$sample]);

        $samples = $this->viewModel()->getSamples($product);

        self::assertSame('31', $samples[0]['sample_id']);
        self::assertSame('url', $samples[0]['type']);
        self::assertNull($samples[0]['file']);
    }

    private function viewModel(): DownloadableLinks
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([
            [Link::XML_PATH_LINKS_TITLE, 'store', null, 'Links'],
            [Sample::XML_PATH_SAMPLES_TITLE, 'store', null, 'Samples'],
            [Link::XML_PATH_DEFAULT_DOWNLOADS_NUMBER, 'store', null, '0'],
            [Link::XML_PATH_CONFIG_IS_SHAREABLE, 'store', null, '0'],
        ]);

        $catalogHelper = $this->createStub(CatalogHelper::class);
        $catalogHelper->method('isPriceGlobal')->willReturn(true);

        $file = $this->createStub(DownloadableFile::class);
        $file->method('getFilePath')->willReturnCallback(
            static fn (string $base, string $name): string => $base . $name
        );
        $file->method('ensureFileInFilesystem')->willReturnCallback(
            fn (string $path): bool => $this->disk[$path] ?? false
        );
        $file->method('getFileFromPathFile')->willReturnCallback(
            static fn (string $path): string => basename($path)
        );
        $file->method('getFileSize')->willReturn(2048);

        $domains = $this->createStub(DomainManagerInterface::class);
        $domains->method('getDomains')->willReturn(['example.com']);

        $linkModel = $this->createStub(Link::class);
        $linkModel->method('getBasePath')->willReturn('downloadable/files/links');
        $linkModel->method('getBaseSamplePath')->willReturn('downloadable/files/link_samples');

        $sampleModel = $this->createStub(Sample::class);
        $sampleModel->method('getBasePath')->willReturn('downloadable/files/samples');

        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static fn (string $route): string => 'https://admin.test/' . $route
        );

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturnCallback(function (int $storeId): Store {
            $currency = $this->createStub(Currency::class);
            $currency->method('getCurrencySymbol')->willReturn($storeId === 2 ? '£' : '€');
            $store = $this->createStub(Store::class);
            $store->method('getBaseCurrency')->willReturn($currency);

            return $store;
        });

        return new DownloadableLinks(
            $scopeConfig,
            $catalogHelper,
            $file,
            $domains,
            $linkModel,
            $sampleModel,
            $url,
            $storeManager
        );
    }

    /**
     * @param int $storeId
     * @param list<Link> $links
     * @param list<Sample> $samples
     * @return Product
     */
    private function product(int $storeId, array $links, array $samples = []): Product
    {
        $type = $this->createStub(DownloadableType::class);
        $type->method('getLinks')->willReturn($links);
        $type->method('getSamples')->willReturn($samples);

        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn(DownloadableType::TYPE_DOWNLOADABLE);
        $product->method('getId')->willReturn('52');
        $product->method('getStoreId')->willReturn($storeId);
        $product->method('getTypeInstance')->willReturn($type);

        return $product;
    }

    /**
     * @param array<string, mixed> $data
     * @return Link
     */
    private function link(array $data): Link
    {
        $data += [
            'link_id' => '7',
            'title' => 'Guide',
            'price' => '0',
            'number_of_downloads' => 0,
            'is_shareable' => 2,
            'link_type' => 'file',
            'link_url' => null,
            'link_file' => null,
            'sample_type' => null,
            'sample_url' => null,
            'sample_file' => null,
            'sort_order' => 1,
            'store_title' => null,
            'website_price' => null,
        ];

        $link = $this->createStub(Link::class);
        $link->method('getId')->willReturn($data['link_id']);
        $link->method('getTitle')->willReturn($data['title']);
        $link->method('getPrice')->willReturn($data['price']);
        $link->method('getNumberOfDownloads')->willReturn($data['number_of_downloads']);
        $link->method('getIsShareable')->willReturn($data['is_shareable']);
        $link->method('getLinkType')->willReturn($data['link_type']);
        $link->method('getLinkUrl')->willReturn($data['link_url']);
        $link->method('getLinkFile')->willReturn($data['link_file']);
        $link->method('getSampleType')->willReturn($data['sample_type']);
        $link->method('getSampleUrl')->willReturn($data['sample_url']);
        $link->method('getSampleFile')->willReturn($data['sample_file']);
        $link->method('getSortOrder')->willReturn($data['sort_order']);
        $link->method('getData')->willReturnCallback(
            static fn (string $key) => $data[$key] ?? null
        );

        return $link;
    }
}
