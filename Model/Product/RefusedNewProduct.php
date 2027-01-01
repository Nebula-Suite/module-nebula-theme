<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Filter\DateTime as DateTimeFilter;
use Magento\Catalog\Model\Product\Option;
use Magento\Catalog\Model\Product\Option\ValueFactory;
use Magento\Catalog\Model\Product\OptionFactory;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\Gallery;
use Magento\CatalogInventory\Api\Data\StockItemInterfaceFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Exception\LocalizedException;
use Nebula\Form\Block\EavForm;

/**
 * Hands the input of a refused save back to the form of a product that does not exist yet.
 *
 * Core parks that input in the DataPersistor and its own form reads it back once (`Modifier\Eav::modifyData()`).
 * It parks the input of an existing product under the same key and names neither product, type nor attribute set in
 * it, so Nebula's form posts CONTEXT_FIELD and only input carrying the same context is taken.
 */
class RefusedNewProduct
{
    /** The type and attribute set a new product form was opened with; posted empty for an existing product. */
    public const CONTEXT_FIELD = 'nebula_new_product';

    /** Set on the product while it carries refused input, so a snippet can tell it from a blank new product. */
    public const FLAG = EavForm::REFILLED;
    public const STOCK_ITEM = '_refused_stock_item';
    public const SOURCE_ROWS = '_refused_source_rows';
    public const LINKS = '_refused_links';

    private const PERSISTOR_KEY = 'catalog_product';
    private const LINK_TYPES = ['related', 'upsell', 'crosssell'];
    private const ROLES = ['image', 'small_image', 'thumbnail', 'swatch_image'];

    /** Core also acts on keys the form never posts: `recreate` moves the file of a stored picture. */
    private const PICTURE_KEYS = [
        'value_id', 'new_file', 'label', 'position', 'disabled', 'media_type',
        'label_use_default', 'position_use_default', 'disabled_use_default',
        'video_provider', 'video_url', 'video_title', 'video_description', 'video_metadata',
        'video_title_use_default', 'video_description_use_default',
    ];

    /** Where core puts a product picture, below the product media folder: two folders of one character and a name. */
    private const PICTURE_PATH = '~^/[a-z0-9_-]/[a-z0-9_-]/[a-z0-9_-][a-z0-9_.-]*$~iD';

    public function __construct(
        private readonly DataPersistorInterface $dataPersistor,
        private readonly OptionFactory $optionFactory,
        private readonly ValueFactory $optionValueFactory,
        private readonly StockItemInterfaceFactory $stockItemFactory,
        private readonly CollectionFactory $productCollectionFactory,
        private readonly EavConfig $eavConfig,
        private readonly DateTimeFilter $dateTimeFilter,
        private readonly Gallery $gallery,
        private readonly ProductResource $productResource
    ) {
    }

    /**
     * What a new product form posts to say which product its input belongs to.
     *
     * @param string $typeId
     * @param string $attributeSetId
     * @return string
     */
    public function context(string $typeId, string $attributeSetId): string
    {
        return $typeId . ':' . $attributeSetId;
    }

    /**
     * Puts the refused input on the unsaved product and forgets it, whether or not it belonged to this form.
     *
     * @param Product $product carrying its type, attribute set and store
     * @return array<string, mixed> the typed field values, empty when there is nothing to restore
     */
    public function restoreTo(Product $product): array
    {
        $input = $this->dataPersistor->get(self::PERSISTOR_KEY);
        $this->dataPersistor->clear(self::PERSISTOR_KEY);

        $context = $this->context((string) $product->getTypeId(), (string) $product->getAttributeSetId());
        if (!is_array($input) || ($input[self::CONTEXT_FIELD] ?? null) !== $context) {
            return [];
        }
        if (!is_array($input['product'] ?? null)) {
            return [];
        }

        // Nothing ticked posts no key at all.
        $fields = $input['product'] + ['website_ids' => [], 'category_ids' => []];
        $fields = array_diff_key($fields, array_flip(['entity_id', 'type_id', 'attribute_set_id', 'store_id']));
        $options = $this->options((array) ($fields['options'] ?? []), $product);
        unset($fields['options']);
        $fields = $this->withStoredDates($this->withPictures($fields));

        $product->addData($fields);
        $product->setData('options', $options);
        $product->setData(self::FLAG, true);
        $product->setData(self::STOCK_ITEM, $this->stockItem($fields));
        $product->setData(self::SOURCE_ROWS, $this->sourceRows($input));
        $product->setData(self::LINKS, $this->links((array) ($input['links'] ?? [])));

        return $fields;
    }

    /**
     * Forgets the input of a new product that was saved before something after the save failed.
     *
     * Core parks the input then too, but goes on to the edit page, so the next new product would open with it.
     *
     * @param int $productId The id the save gave the product; it stays on the model when the save is rolled back.
     * @return void
     */
    public function forgetIfSaved(int $productId): void
    {
        $input = $this->dataPersistor->get(self::PERSISTOR_KEY);
        if ($productId === 0 || !is_array($input) || ($input[self::CONTEXT_FIELD] ?? '') === '') {
            return;
        }
        if ($this->productResource->getProductsSku([$productId]) !== []) {
            $this->dataPersistor->clear(self::PERSISTOR_KEY);
        }
    }

    /**
     * Whether the form will come back with fewer pictures than the refused save posted.
     *
     * @param array<int|string, mixed> $postedImages
     * @return bool
     */
    public function losesPictures(array $postedImages): bool
    {
        $input = $this->dataPersistor->get(self::PERSISTOR_KEY);
        if (!is_array($input) || ($input[self::CONTEXT_FIELD] ?? '') === '') {
            return false;
        }
        $posted = array_filter($postedImages, static fn ($image): bool => is_array($image) && empty($image['removed']));

        return count($this->pictures($input['product']['media_gallery']['images'] ?? null)) < count($posted);
    }

    /**
     * @param array<int|string, mixed> $rows
     * @param Product $product
     * @return list<Option>
     */
    private function options(array $rows, Product $product): array
    {
        $options = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !empty($row['is_delete'])) {
                continue;
            }
            $values = [];
            foreach ((array) ($row['values'] ?? []) as $value) {
                if (is_array($value) && empty($value['is_delete'])) {
                    $values[] = $this->optionValueFactory->create()->setData($value);
                }
            }
            unset($row['values']);
            $option = $this->optionFactory->create()->setData($row);
            $option->setProduct($product);
            $option->setValues($values);
            $options[] = $option;
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $fields
     * @return \Magento\CatalogInventory\Api\Data\StockItemInterface|null
     */
    private function stockItem(array $fields): ?object
    {
        $posted = (array) ($fields['quantity_and_stock_status'] ?? []) + (array) ($fields['stock_data'] ?? []);

        return $posted === [] ? null : $this->stockItemFactory->create(['data' => $posted]);
    }

    /**
     * @param array<string, mixed> $input
     * @return list<array<string, mixed>>|null Null where the form showed no stock per source.
     */
    private function sourceRows(array $input): ?array
    {
        if (!in_array('sources', (array) ($input['nebula_sections'] ?? []), true)) {
            return null;
        }

        return array_values(array_filter(
            (array) ($input['sources']['assigned_sources'] ?? []),
            static fn ($row): bool => is_array($row) && is_string($row['source_code'] ?? null)
        ));
    }

    /**
     * @param array<string, mixed> $posted
     * @return array<string, list<Product>> per link type, in the posted order
     */
    private function links(array $posted): array
    {
        $links = [];
        foreach (self::LINK_TYPES as $type) {
            $rows = array_filter((array) ($posted[$type] ?? []), is_array(...));
            usort($rows, static fn (array $a, array $b): int => ($a['position'] ?? 0) <=> ($b['position'] ?? 0));
            $ids = array_map('intval', array_column($rows, 'id'));
            if ($ids === []) {
                continue;
            }
            $collection = $this->productCollectionFactory->create();
            $collection->addAttributeToSelect(['name', 'sku', 'price', 'thumbnail', 'small_image']);
            $collection->addIdFilter($ids);
            $links[$type] = [];
            foreach ($ids as $id) {
                $linked = $collection->getItemById($id);
                if ($linked instanceof Product) {
                    $links[$type][] = $linked;
                }
            }
        }

        return $links;
    }

    /**
     * Turns posted dates into what a loaded product carries, with the filter core's save reads them by.
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function withStoredDates(array $fields): array
    {
        foreach ($this->eavConfig->getEntityAttributes(Product::ENTITY) as $code => $attribute) {
            if (($fields[$code] ?? '') === '' || $attribute->getBackendType() !== 'datetime') {
                continue;
            }
            try {
                $fields[$code] = $this->dateTimeFilter->filter($fields[$code]);
            } catch (LocalizedException) {
                $fields[$code] = null;
            }
        }

        return $fields;
    }

    /**
     * Keeps the pictures the refused save had already moved to the product media folder.
     *
     * Core takes them from there when the form posts them again, with the gallery id that was rolled back. The
     * paths come from the request, so nothing here reads, copies or moves a file by them.
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function withPictures(array $fields): array
    {
        $images = $this->pictures($fields['media_gallery']['images'] ?? null);
        $fields['media_gallery'] = ['images' => array_values($images)];
        foreach (self::ROLES as $role) {
            $file = $fields[$role] ?? null;
            $fields[$role] = is_string($file) && isset($images[$file]) ? $file : null;
        }

        return $fields;
    }

    /**
     * The pictures that can be posted again, by path.
     *
     * Core needs the gallery id to take a picture from the product media folder. The refused save rolled that row
     * back, so an id that still exists belongs to another product.
     *
     * @param mixed $posted
     * @return array<string, array<string, mixed>>
     */
    private function pictures(mixed $posted): array
    {
        $images = [];
        foreach ((array) $posted as $image) {
            $file = is_array($image) && empty($image['removed']) ? ($image['new_file'] ?? null) : null;
            $valueId = is_array($image) && is_scalar($image['value_id'] ?? null) ? (int) $image['value_id'] : 0;
            if ($valueId > 0 && is_string($file) && preg_match(self::PICTURE_PATH, $file) === 1) {
                $images[$file] = ['file' => $file, 'value_id' => $valueId]
                    + array_intersect_key($image, array_flip(self::PICTURE_KEYS));
            }
        }
        if ($images === []) {
            return [];
        }

        $connection = $this->gallery->getConnection();
        $stored = array_map('intval', $connection->fetchCol(
            $connection->select()
                ->from($this->gallery->getMainTable(), 'value_id')
                ->where('value_id IN (?)', array_column($images, 'value_id'))
        ));

        return array_filter($images, static fn (array $image): bool => !in_array($image['value_id'], $stored, true));
    }
}
