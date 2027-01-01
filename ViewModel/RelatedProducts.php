<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Theme\Model\Product\RefusedNewProduct;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * ViewModel for the `related_products` snippet (related/upsell/crosssell).
 * Normalises the three link-type collections behind one lookup.
 */
class RelatedProducts implements ArgumentInterface
{
    /** @var array<string, string> link type alias → collection method on Product */
    private const COLLECTION_METHOD_MAP = [
        'related' => 'getRelatedProductCollection',
        'upsell' => 'getUpSellProductCollection',
        'crosssell' => 'getCrossSellProductCollection',
    ];

    public function __construct(
        private readonly ProductThumbnailResolver $thumbnailResolver,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @return list<array{id: int, sku: string, name: string, price: float|null, thumbnail: string}>
     */
    public function getLinkedProducts(?Product $entity, string $linkType): array
    {
        if ($entity === null) {
            return [];
        }

        $method = self::COLLECTION_METHOD_MAP[$linkType] ?? self::COLLECTION_METHOD_MAP['related'];
        if (!method_exists($entity, $method)) {
            return [];
        }

        if ($entity->getData(RefusedNewProduct::FLAG)) {
            return $this->rows($entity->getData(RefusedNewProduct::LINKS)[$linkType] ?? []);
        }

        try {
            $collection = $entity->$method();
            $collection->addAttributeToSelect(['name', 'sku', 'price', 'thumbnail', 'small_image']);
            // The picker posts each row's index as its position, so it must list them in stored order.
            $collection->setPositionOrder();
        } catch (Throwable $exception) {
            /*
             * The selector renders one hidden input per linked product, so an empty list emits no
             * inputs at all — and `Helper::setProductLinks()` clears the product's links before
             * rebuilding them from what was posted. A failed read therefore does not just show an
             * empty panel: it deletes every related, up-sell or cross-sell link the next time the
             * product is saved.
             *
             * The estate has been here before, with the hidden `category_products` field that
             * removed 247 of 347 assignments. The fallback stands until the owner decides
             * otherwise (P2-B3); what it must not do is happen quietly.
             */
            $this->logger->error(
                sprintf(
                    'Nebula: %s links for product %s could not be read; the panel renders empty '
                    . 'and a save will remove them.',
                    $linkType,
                    (string) $entity->getSku()
                ),
                ['exception' => $exception]
            );

            return [];
        }

        return $this->rows($collection);
    }

    /**
     * @param iterable<Product> $linked
     * @return list<array{id: int, sku: string, name: string, price: float|null, thumbnail: string}>
     */
    private function rows(iterable $linked): array
    {
        $products = [];
        foreach ($linked as $product) {
            $products[] = [
                'id' => (int) $product->getId(),
                'sku' => (string) $product->getSku(),
                'name' => (string) $product->getName(),
                'price' => $product->getPrice() ? (float) $product->getPrice() : null,
                'thumbnail' => $this->thumbnailResolver->resolve($product),
            ];
        }

        return $products;
    }

    public function resolveLinkType(string $sectionLabel): string
    {
        $label = strtolower($sectionLabel);
        if (str_contains($label, 'upsell')) {
            return 'upsell';
        }
        if (str_contains($label, 'cross')) {
            return 'crosssell';
        }

        return 'related';
    }
}
