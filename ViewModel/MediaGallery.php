<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Catalog\Helper\ImageFactory;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Gallery\DefaultValueProcessor;
use Magento\Catalog\Model\Product\Media\Config as MediaConfig;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\Store;
use Nebula\Theme\Model\ProductImageFormats;
use Throwable;

/**
 * ViewModel for the `media_gallery` snippet. Builds the payload that
 * the Alpine media-gallery widget consumes on init — thumbnails,
 * positions, roles.
 */
class MediaGallery implements ArgumentInterface
{
    /** Video fields core's gallery posts back; Nebula does not edit videos yet, so it passes them through. */
    private const VIDEO_FIELDS = ['video_provider', 'video_url', 'video_title', 'video_description', 'video_metadata'];

    /** The roles the gallery renders, which are the ones it must say it inherits at a store view. */
    public const ROLES = ['image', 'small_image', 'thumbnail', 'swatch_image'];

    public function __construct(
        private readonly MediaConfig $mediaConfig,
        private readonly ImageFactory $imageHelperFactory,
        private readonly ProductImageFormats $formats,
        private readonly DefaultValueProcessor $defaultValueProcessor
    ) {
    }

    /**
     * The file dialog's `accept`, derived from what this install's image adapter can decode.
     *
     * It was hardcoded to `image/jpeg,image/png,image/gif`. That was honest while nothing widened
     * the controller, and would have become a lie the moment something did — so it now reads the
     * same class the upload plugin reads, and the two cannot disagree.
     */
    public function getUploadAccept(): string
    {
        return $this->formats->getAcceptAttribute();
    }

    /**
     * The formats named under the drop zone, upper-cased the way the label already read.
     */
    public function getUploadFormatsLabel(): string
    {
        return implode(', ', array_map('strtoupper', $this->formats->getExtensions()));
    }

    /**
     * @param array<int, array<string, mixed>> $existingImages
     * @return list<array<string, mixed>>
     */
    public function buildImagesData(?Product $entity, array $existingImages): array
    {
        // At a store view core posts which values are inherited. Without those flags every label,
        // position and visibility is written back as a store-level copy and stops following the
        // default, on a save that changed nothing.
        $inherits = $entity !== null && $this->isStoreView($entity);
        if ($inherits) {
            $existingImages = $this->defaultValueProcessor->process($entity, ['images' => $existingImages])['images']
                ?? $existingImages;
        }

        $imagesData = [];
        foreach ($existingImages as $img) {
            $filePath = (string) ($img['file'] ?? '');
            // Set only on a picture back from a refused save. Its path came from the request, so it is linked
            // and never resized, which would write a copy of the file it names.
            $newFile = $img['new_file'] ?? null;
            $thumbUrl = $newFile === null
                ? $this->resolveThumbUrl($entity, $filePath)
                : $this->mediaConfig->getMediaUrl($filePath);
            $imagesData[] = [
                'value_id' => $img['value_id'] ?? null,
                'file' => $filePath,
                'new_file' => $newFile,
                'url' => $thumbUrl,
                'source_url' => $this->mediaConfig->getMediaUrl($filePath),
                'label' => (string) ($img['label'] ?? ''),
                'position' => (int) ($img['position'] ?? 0),
                'disabled' => (bool) ($img['disabled'] ?? false),
                'removed' => false,
                'media_type' => (string) ($img['media_type'] ?? 'image'),
                'video' => ($img['media_type'] ?? 'image') === 'image'
                    ? []
                    : array_intersect_key($img, array_flip(self::VIDEO_FIELDS)),
                'new' => false,
                // One shape at every scope: a missing key reads as undefined in a binding, and Alpine
                // turns that into a present boolean attribute.
                'use_default' => [
                    'inheritable' => $inherits,
                    'label' => $inherits && (bool) ($img['label_use_default'] ?? true),
                    'disabled' => $inherits && (bool) ($img['disabled_use_default'] ?? true),
                ],
            ];
            if ($inherits && $imagesData[array_key_last($imagesData)]['video'] !== []) {
                foreach (['video_title_use_default', 'video_description_use_default'] as $flag) {
                    $imagesData[array_key_last($imagesData)]['video'][$flag] = (int) ($img[$flag] ?? 1);
                }
            }
        }

        usort(
            $imagesData,
            static fn (array $a, array $b): int => $a['position'] <=> $b['position']
        );

        return $imagesData;
    }

    /**
     * Whether the gallery's stored positions are still the default order at this store view.
     *
     * Core keeps one flag for the whole gallery: a store view either inherits the order or owns it.
     *
     * @param Product|null $entity
     * @param array<int, array<string, mixed>> $existingImages
     * @return bool|null Null at the default scope, where nothing is inherited.
     */
    public function positionUsesDefault(?Product $entity, array $existingImages): ?bool
    {
        if ($entity === null || !$this->isStoreView($entity)) {
            return null;
        }
        foreach ($this->defaultValueProcessor->process($entity, ['images' => $existingImages])['images'] ?? [] as $img) {
            if (isset($img['position_use_default'])) {
                return (bool) $img['position_use_default'];
            }
        }

        return true;
    }

    /**
     * Which roles this store view inherits rather than sets itself, the same test core's gallery uses.
     *
     * @param Product|null $entity
     * @return array<string, bool>|null Null at the default scope.
     */
    public function roleUsesDefault(?Product $entity): ?array
    {
        if ($entity === null || !$this->isStoreView($entity)) {
            return null;
        }
        $roles = [];
        foreach (self::ROLES as $role) {
            $roles[$role] = !$entity->getExistsStoreValueFlag($role);
        }

        return $roles;
    }

    private function isStoreView(Product $entity): bool
    {
        return (int) $entity->getStoreId() !== Store::DEFAULT_STORE_ID;
    }

    private function resolveThumbUrl(?Product $entity, string $filePath): string
    {
        if ($entity === null || $filePath === '') {
            return $this->mediaConfig->getMediaUrl($filePath);
        }

        try {
            return (string) $this->imageHelperFactory->create()
                ->init($entity, 'product_listing_thumbnail')
                ->setImageFile($filePath)
                ->resize(150)
                ->getUrl();
        } catch (Throwable) {
            return $this->mediaConfig->getMediaUrl($filePath);
        }
    }
}
