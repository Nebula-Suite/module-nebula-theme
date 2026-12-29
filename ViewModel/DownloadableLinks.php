<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Model\Product;
use Magento\Downloadable\Api\DomainManagerInterface;
use Magento\Downloadable\Helper\File as DownloadableFile;
use Magento\Downloadable\Model\Link;
use Magento\Downloadable\Model\Product\Type as DownloadableType;
use Magento\Downloadable\Model\Sample;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\ValidatorException;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Form\Model\Field\PriceValue;

/**
 * ViewModel for the `downloadable_links` snippet: the product's links and
 * samples in the shape Magento's own save plugin reads back
 * (`Controller\Adminhtml\Product\Initialization\Helper\Plugin\Downloadable`),
 * so an untouched section posts exactly what is stored.
 *
 * Two deliberate departures from core's form provider. Titles are handed over
 * raw, because core escapes them into the value and a title with `&` gains an
 * `&amp;` on every save. A stored file that is missing from disk is kept, with
 * `missing` set, because core drops it and the next save then fails with
 * "Link file not provided".
 */
class DownloadableLinks implements ArgumentInterface
{
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly CatalogHelper $catalogHelper,
        private readonly DownloadableFile $downloadableFile,
        private readonly DomainManagerInterface $domainManager,
        private readonly Link $linkModel,
        private readonly Sample $sampleModel,
        private readonly UrlInterface $urlBuilder,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Build the section's whole Alpine config for one product.
     *
     * @param Product $product
     * @param string $formKey
     * @return array<string, mixed>
     */
    public function getConfig(Product $product, string $formKey): array
    {
        $isDownloadable = $product->getTypeId() === DownloadableType::TYPE_DOWNLOADABLE
            && $product->getId();
        $storeId = (int) $product->getStoreId();

        $currency = $this->storeManager->getStore($storeId)->getBaseCurrency();

        return [
            'isDownloadable' => $product->getTypeId() === DownloadableType::TYPE_DOWNLOADABLE,
            'hasWeight' => (bool) $product->getTypeInstance()->hasWeight(),
            'currencySymbol' => (string) ($currency->getCurrencySymbol() ?: $currency->getCode()),
            'basePrice' => (float) $product->getPrice(),
            'links' => $isDownloadable ? $this->getLinks($product) : [],
            'samples' => $isDownloadable ? $this->getSamples($product) : [],
            'linksTitle' => (string) ($isDownloadable
                ? $product->getData('links_title')
                : $this->config(Link::XML_PATH_LINKS_TITLE)),
            'samplesTitle' => (string) ($isDownloadable
                ? $product->getData('samples_title')
                : $this->config(Sample::XML_PATH_SAMPLES_TITLE)),
            'linksPurchasedSeparately' => $isDownloadable
                ? (bool) $product->getData('links_purchased_separately')
                : true,
            'isStoreView' => $storeId !== 0,
            'priceIsWebsiteScoped' => !$this->catalogHelper->isPriceGlobal(),
            'defaultDownloads' => (int) $this->config(Link::XML_PATH_DEFAULT_DOWNLOADS_NUMBER),
            'shareableByConfig' => (bool) $this->config(Link::XML_PATH_CONFIG_IS_SHAREABLE),
            'domains' => array_values($this->domainManager->getDomains()),
            'uploadUrl' => $this->urlBuilder->getUrl('adminhtml/downloadable_file/upload'),
            'formKey' => $formKey,
        ];
    }

    /**
     * @param Product $product
     * @return list<array<string, mixed>>
     */
    public function getLinks(Product $product): array
    {
        $isStoreView = (int) $product->getStoreId() !== 0;
        $rows = [];

        /** @var Link $link */
        foreach ($product->getTypeInstance()->getLinks($product) as $link) {
            $row = [
                'link_id' => (string) $link->getId(),
                'title' => (string) $link->getTitle(),
                'price' => PriceValue::format($link->getPrice() ?: 0),
                'number_of_downloads' => (int) $link->getNumberOfDownloads(),
                'is_shareable' => (string) (int) $link->getIsShareable(),
                'type' => (string) $link->getLinkType(),
                'link_url' => (string) $link->getLinkUrl(),
                'file' => $this->describeFile(
                    $this->linkModel->getBasePath(),
                    (string) $link->getLinkFile(),
                    $this->urlBuilder->getUrl(
                        'adminhtml/downloadable_product_edit/link',
                        ['id' => $link->getId(), 'type' => 'link', '_secure' => true]
                    )
                ),
                'sample_type' => (string) $link->getSampleType(),
                'sample_url' => (string) $link->getSampleUrl(),
                'sample_file' => $this->describeFile(
                    $this->linkModel->getBaseSamplePath(),
                    (string) $link->getSampleFile(),
                    $this->urlBuilder->getUrl(
                        'adminhtml/downloadable_product_edit/link',
                        ['id' => $link->getId(), 'type' => 'sample', '_secure' => true]
                    )
                ),
                'sort_order' => (int) $link->getSortOrder(),
            ];

            if ($isStoreView) {
                $row['use_default_title'] = !$link->getData('store_title');
                $row['use_default_price'] = !$link->getData('website_price');
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param Product $product
     * @return list<array<string, mixed>>
     */
    public function getSamples(Product $product): array
    {
        $isStoreView = (int) $product->getStoreId() !== 0;
        $rows = [];

        /** @var Sample $sample */
        foreach ($product->getTypeInstance()->getSamples($product) as $sample) {
            $row = [
                'sample_id' => (string) $sample->getId(),
                'title' => (string) $sample->getTitle(),
                'type' => (string) $sample->getSampleType(),
                'sample_url' => (string) $sample->getSampleUrl(),
                'file' => $this->describeFile(
                    $this->sampleModel->getBasePath(),
                    (string) $sample->getSampleFile(),
                    $this->urlBuilder->getUrl(
                        'adminhtml/downloadable_product_edit/sample',
                        ['id' => $sample->getId(), '_secure' => true]
                    )
                ),
                'sort_order' => (int) $sample->getSortOrder(),
            ];

            if ($isStoreView) {
                $row['use_default_title'] = !$sample->getData('store_title');
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Describe one stored file the way the upload endpoint describes a new one.
     *
     * @param string $basePath
     * @param string $file Path relative to $basePath, as stored on the row.
     * @param string $previewUrl
     * @return array{file: string, name: string, size: int, status: string, url: string, missing: bool}|null
     */
    private function describeFile(string $basePath, string $file, string $previewUrl): ?array
    {
        if ($file === '') {
            return null;
        }

        $path = $this->downloadableFile->getFilePath($basePath, $file);
        try {
            $present = (bool) $this->downloadableFile->ensureFileInFilesystem($path);
        } catch (ValidatorException) {
            $present = false;
        }

        return [
            'file' => $file,
            'name' => (string) $this->downloadableFile->getFileFromPathFile($file),
            'size' => $present ? (int) $this->downloadableFile->getFileSize($path) : 0,
            'status' => 'old',
            'url' => $present ? $previewUrl : '',
            'missing' => !$present,
        ];
    }

    /**
     * @param string $path
     * @return mixed
     */
    private function config(string $path): mixed
    {
        return $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE);
    }
}
