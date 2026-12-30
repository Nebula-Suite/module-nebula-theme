<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Template;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\ObjectManagerInterface;
use Nebula\Theme\ViewModel\HeaderDate;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The dashboard loads from a layout cached before an upgrade, and leaves its sales panels out for a
 * role without the sales right.
 */
class DashboardTemplateTest extends TestCase
{
    private const TEMPLATE = __DIR__
        . '/../../../../theme-adminhtml-nebula/Magento_Backend/templates/dashboard/index.phtml';

    private mixed $previousObjectManager;

    protected function setUp(): void
    {
        $this->previousObjectManager = (new ReflectionProperty(ObjectManager::class, '_instance'))->getValue();

        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturn($this->createStub(Session::class));
        ObjectManager::setInstance($objectManager);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(ObjectManager::class, '_instance'))->setValue(null, $this->previousObjectManager);
    }

    public function testLoadsWithoutTheLifetimeSalesArgument(): void
    {
        $html = $this->render();

        self::assertStringContainsString('nebula-dashboard-page', $html);
        self::assertStringNotContainsString('nebula-dashboard-lifetime-card', $html);
    }

    public function testShowsTheSalesPanelsWithTheSalesRight(): void
    {
        $html = $this->render();

        self::assertStringContainsString('Sales Overview', $html);
        self::assertStringContainsString('Recent Orders', $html);
        self::assertStringContainsString('nebulaDashboardTabs', $html);
        self::assertStringNotContainsString('lg:col-span-3', $html);
    }

    public function testLeavesOutTheSalesPanelsWithoutTheSalesRight(): void
    {
        $html = $this->render(false);

        self::assertStringNotContainsString('Sales Overview', $html);
        self::assertStringNotContainsString('Recent Orders', $html);
        self::assertStringNotContainsString('Bestsellers', $html);
        self::assertStringNotContainsString('nebulaDashboardTabs', $html);
        self::assertStringContainsString('space-y-6 lg:col-span-3', $html);
        self::assertStringContainsString('Quick Links', $html);
    }

    /**
     * @param bool $canSeeSales
     * @return string
     */
    private function render(bool $canSeeSales = true): string
    {
        $headerDate = $this->createStub(HeaderDate::class);
        $headerDate->method('hour')->willReturn(9);

        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($canSeeSales);

        $block = new class ($headerDate, $authorization) {
            public function __construct(
                private readonly HeaderDate $headerDate,
                private readonly AuthorizationInterface $authorization,
            ) {
            }

            public function getAuthorization(): AuthorizationInterface
            {
                return $this->authorization;
            }

            public function getData(string $key): ?HeaderDate
            {
                return $key === 'header_date' ? $this->headerDate : null;
            }

            public function getChildBlock(string $alias): bool
            {
                return false;
            }

            public function getChildHtml(string $alias): string
            {
                return $alias === 'diagrams' ? 'chart' : '';
            }

            public function getRequest(): object
            {
                return new class {
                    public function getParam(string $name): ?string
                    {
                        return null;
                    }
                };
            }

            public function getLayout(): object
            {
                return new class {
                    public function createBlock(string $class): object
                    {
                        return new class {
                            public function toHtml(): string
                            {
                                return '';
                            }
                        };
                    }
                };
            }

            public function getUrl(string $path, array $params = []): string
            {
                return $path;
            }

            public function getFormKey(): string
            {
                return 'key';
            }

            public function escapeHtml(mixed $value): string
            {
                return (string) $value;
            }

            public function escapeHtmlAttr(mixed $value): string
            {
                return (string) $value;
            }

            public function escapeUrl(string $url): string
            {
                return $url;
            }
        };

        ob_start();
        try {
            include self::TEMPLATE;
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }
}
