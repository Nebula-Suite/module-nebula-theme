<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel\Dashboard;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Nebula\Theme\Model\Dashboard\Service\FixedScope;
use Nebula\Theme\Model\Dashboard\Service\WidgetCache;
use Nebula\Theme\Model\Dashboard\Service\WidgetScope;
use Nebula\Theme\Test\Unit\Model\Dashboard\WidgetDataServices;
use Nebula\Theme\ViewModel\Dashboard\KpiTiles;
use Nebula\Theme\ViewModel\Dashboard\SalesFigures;
use Nebula\Theme\ViewModel\Dashboard\Trend;
use Psr\Log\LoggerInterface;

/**
 * What the sales chart and the sales cards share: the sales right, the cache and the texts of days.
 */
trait SalesWidgetServices
{
    use WidgetDataServices;

    private bool $maySeeSales = true;

    /** What the shared cache holds, for every key. */
    private string|false $cached = false;

    private ?LoggerInterface $logger = null;

    private function figures(): SalesFigures
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            fn (string $resource): bool => $resource === KpiTiles::ACL_SALES && $this->maySeeSales
        );
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('load')->willReturn($this->cached);

        return new SalesFigures(
            $authorization,
            new WidgetCache($cache, new Json()),
            $this->logger ?? $this->createStub(LoggerInterface::class)
        );
    }

    private function widgetScope(): WidgetScope
    {
        return new WidgetScope(new FixedScope(2), $this->storeScope());
    }

    private function trend(): Trend
    {
        $locale = $this->createStub(ResolverInterface::class);
        $locale->method('getLocale')->willReturn('en_US');
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('formatDateTime')->willReturnCallback(
            static fn (\DateTimeInterface $day): string => $day->format('j M')
        );

        return new Trend($locale, $timezone);
    }
}
