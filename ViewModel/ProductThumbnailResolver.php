<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Catalog\Helper\ImageFactory;
use Magento\Catalog\Model\Product;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Throwable;

/**
 * Shared helper for ViewModels that need to resolve a product's
 * admin-grid thumbnail URL. Used by `CategoryProducts`, `RelatedProducts`,
 * and the category merchandiser.
 *
 * **On image roles.** Core's adminhtml theme declares `product_listing_thumbnail`
 * at 75x75, which is a row icon. Asking for a larger `$size` from that role does
 * not produce a larger *source* — it scales 75px up, and the result is visibly
 * soft, which is how the merchandiser first shipped. Anything a merchant is
 * meant to look at should pass an `$imageId` declared at the right size in
 * `src/theme-adminhtml-nebula/etc/view.xml` and leave `$size` null so the
 * role's own dimensions apply.
 */
class ProductThumbnailResolver implements ArgumentInterface
{
    public const ROLE_GRID = 'product_listing_thumbnail';
    public const ROLE_CARD = 'nebula_product_card_thumbnail';
    public const ROLE_PICKER = 'nebula_product_picker_thumbnail';

    public function __construct(
        private readonly ImageFactory $imageHelperFactory
    ) {
    }

    /**
     * @param int|null $size explicit pixel size, or null to use the role's own
     *                       declared dimensions (the usual choice for a role
     *                       Nebula declares for a specific slot)
     */
    public function resolve(
        Product $product,
        ?int $size = 60,
        string $imageId = self::ROLE_GRID
    ): string {
        try {
            $image = $this->imageHelperFactory->create()
                ->init($product, $imageId)
                ->setImageFile((string) $product->getThumbnail());

            if ($size !== null) {
                $image->resize($size);
            }

            return (string) $image->getUrl();
        } catch (Throwable) {
            return '';
        }
    }
}
