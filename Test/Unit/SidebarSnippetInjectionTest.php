<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A form shell renders its sidebar snippet through the block, not by hand.
 *
 * `EavForm::renderSidebar()` and `renderSection()` both go through `SectionRenderer`, which is the
 * only thing that injects a snippet's registered ViewModel into the template under `view_model`.
 * A shell that instead builds a `Magento\Framework\View\Element\Template` itself and calls
 * `setTemplate()` reproduces everything except that injection, so the snippet renders in three of
 * the four category shells and throws in the fourth.
 *
 * That is not hypothetical. `form-with-drawer.phtml` was moved off the manual setup when
 * `category_navigation_tree` threw "view_model was not injected"; `form-with-sidebar-tabbed.phtml`
 * had the identical code and was not, so picking the tabbed category layout in Nebula's settings
 * broke the category page for as long as that option existed. The two templates differed by the
 * fix, which is exactly the difference no reviewer sees.
 *
 * The rule is structural, so the test is too: no shell template resolves a snippet and constructs
 * a block for it. If a shell genuinely needs the block — to set data no context carries — name it
 * below with the reason, and make sure it sets `view_model` itself.
 */
final class SidebarSnippetInjectionTest extends TestCase
{
    /** src/module-nebula-theme/Test/Unit is four levels below the package root. */
    private const PACKAGE_ROOT = __DIR__ . '/../../../..';

    /**
     * Templates allowed to build a snippet block by hand, and why.
     *
     * @var array<string, string>
     */
    private const EXEMPT = [];

    public function testNoShellTemplateBuildsItsSidebarSnippetByHand(): void
    {
        $offenders = [];

        foreach ($this->shellTemplates() as $relative => $source) {
            if (!str_contains($source, 'resolveSnippet(')) {
                continue;
            }

            if (!preg_match('/createBlock\(\s*\\\\?Magento\\\\+Framework\\\\+View\\\\+Element\\\\+Template::class/', $source)) {
                continue;
            }

            if (isset(self::EXEMPT[$relative])) {
                continue;
            }

            if (str_contains($source, "setData('view_model'")) {
                continue;
            }

            $offenders[] = $relative;
        }

        self::assertSame(
            [],
            $offenders,
            "These templates resolve a snippet and build its block by hand, so the snippet's "
            . "ViewModel is never injected and any snippet needing one throws at render. Call "
            . '$block->renderSidebar($sidebarRenderer) instead.'
        );
    }

    /**
     * The tabbed shell is the one that regressed, so assert directly that it delegates.
     */
    public function testTheTabbedCategoryShellDelegatesToRenderSidebar(): void
    {
        $path = self::PACKAGE_ROOT
            . '/src/module-nebula-theme/view/adminhtml/templates/eav/form-with-sidebar-tabbed.phtml';

        self::assertFileExists($path);
        self::assertStringContainsString(
            '$block->renderSidebar($sidebarRenderer)',
            (string) file_get_contents($path)
        );
    }

    /**
     * Every category form definition points its sidebar at a snippet, so every shell they name has
     * to be able to render one. Guards against a fifth variant arriving with the old copy-paste.
     */
    public function testEveryCategoryFormShellIsCovered(): void
    {
        $forms = glob(
            self::PACKAGE_ROOT . '/src/module-nebula-theme/view/adminhtml/form/catalog_category_edit*.json'
        ) ?: [];

        self::assertNotEmpty($forms, 'No category form definitions found — the glob is wrong.');

        foreach ($forms as $form) {
            $definition = json_decode((string) file_get_contents($form), true);
            $settings = $definition['settings'] ?? [];

            if (($settings['sidebarRenderer'] ?? '') === '') {
                continue;
            }

            $template = (string) ($settings['template'] ?? '');
            self::assertNotSame('', $template, basename($form) . ' declares a sidebar but no template.');

            $relative = str_replace(
                'Nebula_Theme::',
                'src/module-nebula-theme/view/adminhtml/templates/',
                $template
            );

            self::assertFileExists(
                self::PACKAGE_ROOT . '/' . $relative,
                basename($form) . " names a template that does not exist: {$template}"
            );
        }
    }

    /**
     * @return array<string, string> repo-relative path => source
     */
    private function shellTemplates(): array
    {
        $found = [];
        $dir = self::PACKAGE_ROOT . '/src/module-nebula-theme/view/adminhtml/templates/eav';

        foreach ((glob($dir . '/*.phtml') ?: []) as $path) {
            $found['src/module-nebula-theme/view/adminhtml/templates/eav/' . basename($path)]
                = (string) file_get_contents($path);
        }

        return $found;
    }
}
