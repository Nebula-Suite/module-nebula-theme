<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product;

use Magento\Catalog\Model\Product\Filter\DateTime as DateTimeFilter;
use Magento\Catalog\Model\Product\Option\Value;
use Magento\Catalog\Model\Product\Option\ValueFactory;
use Magento\Catalog\Model\Product\Option;
use Magento\Catalog\Model\Product\OptionFactory;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\Gallery;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Api\Data\StockItemInterfaceFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\ScopeResolverInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Stdlib\DateTime\Filter\DateTime as StdlibDateTimeFilter;
use Magento\Framework\Stdlib\DateTime\Intl\DateFormatterFactory;
use Magento\Framework\Stdlib\DateTime\Timezone;
use Magento\Framework\Stdlib\DateTime;
use Nebula\Theme\Model\Product\RefusedNewProduct;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * What a refused save hands back to the form of a product that does not exist yet.
 */
class RefusedNewProductTest extends TestCase
{
    /** @var array<string, mixed>|null */
    private ?array $stockData = null;
    private string $locale = 'en_US';
    /** @var list<string> gallery ids that exist in the database */
    private array $storedPictures = [];
    /** @var list<int> product ids that exist in the database */
    private array $storedProducts = [];

    public function testInputOfTheSameFormComesBack(): void
    {
        $product = $this->product();

        $fields = $this->subject($this->input(['name' => 'Typed', 'website_ids' => ['2']]))->restoreTo($product);

        self::assertSame('Typed', $fields['name']);
        self::assertSame('Typed', $product->getData('name'));
        self::assertSame(['2'], $product->getData('website_ids'));
        self::assertTrue($product->getData(RefusedNewProduct::FLAG));
    }

    /**
     * @param mixed $input
     */
    #[DataProvider('foreignInput')]
    public function testOtherInputIsDroppedAndForgotten(mixed $input): void
    {
        $product = $this->product();

        // The mocked persistor expects one clear() for every case.
        self::assertSame([], $this->subject($input)->restoreTo($product));
        self::assertNull($product->getData('name'));
        self::assertNull($product->getData(RefusedNewProduct::FLAG));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function foreignInput(): array
    {
        $fields = ['product' => ['name' => 'Typed']];

        return [
            'nothing parked' => [null],
            'another type' => [[RefusedNewProduct::CONTEXT_FIELD => 'virtual:4'] + $fields],
            'another attribute set' => [[RefusedNewProduct::CONTEXT_FIELD => 'simple:9'] + $fields],
            'an existing product' => [[RefusedNewProduct::CONTEXT_FIELD => ''] + $fields],
            'a form without the marker' => [$fields],
            'no product fields' => [[RefusedNewProduct::CONTEXT_FIELD => 'simple:4']],
        ];
    }

    public function testNothingTickedComesBackAsNothingTicked(): void
    {
        $product = $this->product();

        $this->subject($this->input(['name' => 'Typed']))->restoreTo($product);

        self::assertSame([], $product->getData('website_ids'));
        self::assertSame([], $product->getData('category_ids'));
    }

    public function testInputCannotTurnTheFormIntoAnotherProduct(): void
    {
        $product = $this->product();

        $fields = $this->subject($this->input([
            'entity_id' => '12',
            'type_id' => 'bundle',
            'attribute_set_id' => '9',
            'store_id' => '3',
        ]))->restoreTo($product);

        self::assertSame(['website_ids', 'category_ids', 'media_gallery'], array_slice(array_keys($fields), 0, 3));
        self::assertNull($product->getData('entity_id'));
        self::assertSame('simple', $product->getTypeId());
        self::assertSame(4, $product->getAttributeSetId());
    }

    public function testPicturesCoreAlreadyMovedComeBack(): void
    {
        $fields = $this->subject($this->input([
            'image' => '/a/l/alpha_1.jpg',
            'small_image' => '/r/e/removed.jpg',
            'thumbnail' => 'no_selection',
            'media_gallery' => ['images' => [
                'n0' => ['value_id' => '7', 'file' => '/a/l/alpha_1.jpg', 'new_file' => '/a/l/alpha_1.jpg', 'label' => 'A'],
                'n1' => ['value_id' => '8', 'file' => '/r/e/removed.jpg', 'new_file' => '/r/e/removed.jpg', 'removed' => '1'],
                'n2' => ['file' => '/n/o/not-processed.jpg.tmp'],
            ]],
        ]))->restoreTo($this->product());

        self::assertSame(
            [['file' => '/a/l/alpha_1.jpg', 'value_id' => 7, 'new_file' => '/a/l/alpha_1.jpg', 'label' => 'A']],
            $fields['media_gallery']['images']
        );
        self::assertSame('/a/l/alpha_1.jpg', $fields['image']);
        self::assertNull($fields['small_image'], 'a role on a picture that is gone');
        self::assertNull($fields['thumbnail']);
    }

    public function testAPostedFileIsReplacedByTheCheckedPath(): void
    {
        $fields = $this->subject($this->input(['media_gallery' => ['images' => [
            ['value_id' => '7', 'file' => '/../../customer/a/b/photo.jpg', 'new_file' => '/a/l/alpha.jpg'],
        ]]]))->restoreTo($this->product());

        self::assertSame('/a/l/alpha.jpg', $fields['media_gallery']['images'][0]['file']);
    }

    public function testAPictureWithTheGalleryIdOfAStoredPictureIsDropped(): void
    {
        $this->storedPictures = ['8'];

        $fields = $this->subject($this->input([
            'image' => '/b/e/beta.jpg',
            'media_gallery' => ['images' => [
                ['value_id' => '7', 'new_file' => '/a/l/alpha.jpg'],
                ['value_id' => '8', 'new_file' => '/b/e/beta.jpg'],
                ['value_id' => '8 or 1', 'new_file' => '/g/a/gamma.jpg'],
                ['new_file' => '/d/e/delta.jpg'],
            ]],
        ]))->restoreTo($this->product());

        self::assertSame(['/a/l/alpha.jpg'], array_column($fields['media_gallery']['images'], 'file'));
        self::assertNull($fields['image']);
    }

    /**
     * @param array<string, mixed> $parkedImages
     */
    #[DataProvider('parkedPictures')]
    public function testItKnowsWhenPostedPicturesWillNotComeBack(string $context, array $parkedImages, bool $loses): void
    {
        $parked = [
            RefusedNewProduct::CONTEXT_FIELD => $context,
            'product' => ['media_gallery' => ['images' => $parkedImages]],
        ];
        $posted = [
            'n0' => ['file' => '/a/l/alpha.jpg.tmp'],
            'n1' => ['file' => '/b/e/beta.jpg.tmp', 'removed' => '1'],
        ];

        self::assertSame($loses, $this->subject($parked, false)->losesPictures($posted));
    }

    /**
     * @return array<string, array{string, array<string, mixed>, bool}>
     */
    public static function parkedPictures(): array
    {
        $moved = ['n0' => ['value_id' => '7', 'new_file' => '/a/l/alpha.jpg']];

        return [
            'core dropped it' => ['simple:4', [], true],
            'core kept it unmoved' => ['simple:4', ['n0' => ['file' => '/a/l/alpha.jpg.tmp']], true],
            'core moved it' => ['simple:4', $moved, false],
            'an existing product' => ['', [], false],
        ];
    }

    /**
     * @param array<string, mixed>|null $parked
     */
    #[DataProvider('failuresAroundTheSave')]
    public function testInputIsForgottenOnlyOnceTheNewProductExists(?array $parked, int $productId, bool $forgets): void
    {
        $this->storedProducts = [12];

        $this->subject($parked, $forgets)->forgetIfSaved($productId);
    }

    /**
     * @return array<string, array{array<string, mixed>|null, int, bool}>
     */
    public static function failuresAroundTheSave(): array
    {
        $new = [RefusedNewProduct::CONTEXT_FIELD => 'simple:4', 'product' => ['name' => 'Typed']];

        return [
            'failed after the save' => [$new, 12, true],
            'rolled back, with the id left on the model' => [$new, 13, false],
            'refused before the save' => [$new, 0, false],
            'an existing product' => [[RefusedNewProduct::CONTEXT_FIELD => ''] + $new, 12, false],
            'nothing failed' => [null, 12, false],
        ];
    }

    public function testASavedProductLosesNoPictures(): void
    {
        self::assertFalse($this->subject(null, false)->losesPictures([['file' => '/a/l/alpha.jpg.tmp']]));
    }

    public function testAPictureKeepsOnlyTheKeysTheFormPosts(): void
    {
        $fields = $this->subject($this->input(['media_gallery' => ['images' => [[
            'value_id' => '7',
            'file' => '/a/l/alpha.jpg',
            'new_file' => '/a/l/alpha.jpg',
            'label' => 'A',
            'recreate' => '1',
            'path' => '/etc/passwd',
        ]]]]))->restoreTo($this->product());

        self::assertSame(
            ['file' => '/a/l/alpha.jpg', 'value_id' => 7, 'new_file' => '/a/l/alpha.jpg', 'label' => 'A'],
            $fields['media_gallery']['images'][0]
        );
    }

    /**
     * The date field posts the admin locale's numeric date, and every reader of a stored one expects MySQL's.
     */
    #[DataProvider('postedDates')]
    public function testADateComesBackAsCoreWouldStoreIt(string $locale, string $posted, ?string $stored): void
    {
        $this->locale = $locale;
        $product = $this->product();

        $fields = $this->subject($this->input(['special_from_date' => $posted, 'name' => $posted]))->restoreTo($product);

        self::assertSame($stored, $fields['special_from_date']);
        self::assertSame($stored, $product->getData('special_from_date'));
        self::assertSame($posted, $fields['name']);
    }

    /**
     * @return array<string, array{string, string, string|null}>
     */
    public static function postedDates(): array
    {
        return [
            'en_GB day below 12' => ['en_GB', '01/08/2026', '2026-08-01 00:00:00'],
            'en_GB day above 12' => ['en_GB', '13/08/2026', '2026-08-13 00:00:00'],
            'fr_FR day below 12' => ['fr_FR', '01/08/2026', '2026-08-01 00:00:00'],
            'fr_FR day above 12' => ['fr_FR', '13/08/2026', '2026-08-13 00:00:00'],
            'en_US' => ['en_US', '8/1/2026', '2026-08-01 00:00:00'],
            'nl_NL' => ['nl_NL', '1-8-2026', '2026-08-01 00:00:00'],
            'de_DE' => ['de_DE', '1.8.2026', '2026-08-01 00:00:00'],
            'native input' => ['en_GB', '2026-08-01', '2026-08-01 00:00:00'],
            'emptied' => ['en_GB', '', ''],
            'not a date' => ['en_GB', 'notadate', null],
        ];
    }

    /**
     * The class has no file access at all, so a refused path is one the form does not hand on either.
     *
     * @param mixed $path
     */
    #[DataProvider('foreignPaths')]
    public function testAPostedPathOutsideTheProductPicturesIsDropped(mixed $path): void
    {
        $fields = $this->subject($this->input([
            'image' => $path,
            'media_gallery' => ['images' => [['value_id' => '7', 'file' => '/a/l/alpha.jpg', 'new_file' => $path]]],
        ]))->restoreTo($this->product());

        self::assertSame([], $fields['media_gallery']['images']);
        self::assertNull($fields['image']);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function foreignPaths(): array
    {
        return [
            'downloadable' => ['../../downloadable/files/links/b/o/book.jpg'],
            'customer' => ['/../../customer/a/b/photo.jpg'],
            'import' => ['/a/l/../../../../import/prices.csv'],
            'absolute' => ['/etc/passwd'],
            'absolute with short folders' => ['/a/b/c/passwd'],
            'encoded dots' => ['/a/l/%2e%2e/%2e%2e/customer/photo.jpg'],
            'encoded slashes' => ['/a/l/..%2f..%2fcustomer%2fphoto.jpg'],
            'dot folders' => ['/./../photo.jpg'],
            'dot name' => ['/a/l/..'],
            'backslash' => ['/a/l/..\\..\\customer\\photo.jpg'],
            'stream wrapper' => ['phar://a/l/photo.jpg'],
            'null byte' => ["/a/l/photo.jpg\0.png"],
            'trailing newline' => ["/a/l/photo.jpg\n"],
            'array' => [['/a/l/alpha.jpg']],
        ];
    }

    public function testOptionsStockSourcesAndLinksComeBack(): void
    {
        $product = $this->product();
        $input = $this->input([
            'quantity_and_stock_status' => ['qty' => '42', 'is_in_stock' => '0'],
            'stock_data' => ['min_qty' => '3'],
            'options' => [
                ['title' => 'Colour', 'values' => [['title' => 'Red'], ['title' => 'Gone', 'is_delete' => '1']]],
                ['title' => 'Dropped', 'is_delete' => '1'],
            ],
        ]);
        $input['nebula_sections'] = ['sources'];
        $input['sources']['assigned_sources'] = [3 => ['source_code' => 's2', 'quantity' => '17']];
        $input['links'] = [
            'related' => [['id' => '5', 'position' => '2'], ['id' => '6', 'position' => '1'], ['id' => '99', 'position' => '3']],
        ];

        $this->subject($input)->restoreTo($product);

        $options = $product->getData('options');
        self::assertCount(1, $options);
        self::assertSame('Colour', $options[0]->getData('title'));
        self::assertSame(['Red'], array_map(static fn (Value $v): string => $v->getData('title'), $options[0]->getValues()));
        self::assertSame(['qty' => '42', 'is_in_stock' => '0', 'min_qty' => '3'], $this->stockData);
        self::assertSame(
            [['source_code' => 's2', 'quantity' => '17']],
            $product->getData(RefusedNewProduct::SOURCE_ROWS)
        );
        $related = $product->getData(RefusedNewProduct::LINKS)['related'];
        self::assertSame([6, 5], array_map(static fn (Product $p): int => (int) $p->getData('entity_id'), $related));
    }

    public function testUnassigningEverySourceDiffersFromAFormWithoutSources(): void
    {
        $without = $this->product();
        $this->subject($this->input([]))->restoreTo($without);
        self::assertNull($without->getData(RefusedNewProduct::SOURCE_ROWS));

        $none = $this->product();
        $this->subject($this->input([]) + ['nebula_sections' => ['sources']])->restoreTo($none);
        self::assertSame([], $none->getData(RefusedNewProduct::SOURCE_ROWS));
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function input(array $fields): array
    {
        return [RefusedNewProduct::CONTEXT_FIELD => 'simple:4', 'product' => $fields];
    }

    private function product(): Product
    {
        return $this->bare(Product::class)->setData(['type_id' => 'simple', 'attribute_set_id' => 4]);
    }

    /**
     * A real model without its constructor, for its data methods.
     *
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private function bare(string $class): object
    {
        return (new ReflectionClass($class))->newInstanceWithoutConstructor();
    }

    private function subject(mixed $parked, bool $forgets = true): RefusedNewProduct
    {
        $persistor = $this->createMock(DataPersistorInterface::class);
        $persistor->method('get')->with('catalog_product')->willReturn($parked);
        $persistor->expects($forgets ? self::once() : self::never())->method('clear')->with('catalog_product');

        $optionFactory = $this->createStub(OptionFactory::class);
        $optionFactory->method('create')->willReturnCallback(fn (): Option => $this->bare(Option::class));
        $valueFactory = $this->createStub(ValueFactory::class);
        $valueFactory->method('create')->willReturnCallback(fn (): Value => $this->bare(Value::class));

        $stockFactory = $this->createStub(StockItemInterfaceFactory::class);
        $stockFactory->method('create')->willReturnCallback(function (array $arguments): StockItemInterface {
            $this->stockData = $arguments['data'];

            return $this->createStub(StockItemInterface::class);
        });

        $collection = $this->createStub(Collection::class);
        $collection->method('getItemById')->willReturnCallback(
            fn (int $id): ?Product => $id === 99 ? null : $this->bare(Product::class)->setData(['entity_id' => $id])
        );
        $collectionFactory = $this->createStub(CollectionFactory::class);
        $collectionFactory->method('create')->willReturn($collection);

        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchCol')->willReturn($this->storedPictures);
        $gallery = $this->createStub(Gallery::class);
        $gallery->method('getConnection')->willReturn($connection);

        $products = $this->createStub(ProductResource::class);
        $products->method('getProductsSku')->willReturnCallback(fn (array $ids): array => array_map(
            static fn (int $id): array => ['entity_id' => $id, 'sku' => 'S' . $id],
            array_values(array_intersect($ids, $this->storedProducts))
        ));

        return new RefusedNewProduct(
            $persistor,
            $optionFactory,
            $valueFactory,
            $stockFactory,
            $collectionFactory,
            $this->eavConfig(),
            new DateTimeFilter(new StdlibDateTimeFilter($this->timezone())),
            $gallery,
            $products
        );
    }

    private function eavConfig(): EavConfig
    {
        $attribute = fn (string $type): AbstractAttribute => $this->bare(Attribute::class)->setData('backend_type', $type);
        $config = $this->createStub(EavConfig::class);
        $config->method('getEntityAttributes')->willReturn([
            'special_from_date' => $attribute('datetime'),
            'name' => $attribute('varchar'),
        ]);

        return $config;
    }

    private function timezone(): Timezone
    {
        $resolver = $this->createStub(ResolverInterface::class);
        $resolver->method('getLocale')->willReturn($this->locale);

        return new Timezone(
            $this->createStub(ScopeResolverInterface::class),
            $resolver,
            $this->createStub(DateTime::class),
            $this->createStub(ScopeConfigInterface::class),
            'store',
            'general/locale/timezone',
            new DateFormatterFactory()
        );
    }
}
