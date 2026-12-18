<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use PHPUnit\Framework\TestCase;
use Nebula\Theme\ViewModel\ShopInfo;

/**
 * Pins the Composer package name `ShopInfo` looks itself up by.
 *
 * It read `siteation/m2-nebula` until 2026-08-11 — a repository name, never a package name — so
 * Composer answered "not installed", and because `getNebulaVersion()`'s fallback resolves through
 * the *same* constant, the fallback failed with it. The admin footer reported `dev` on every
 * install that ever ran.
 *
 * The oracle is deliberately not "getNebulaVersion() returns 1.0.0-rc1", which would pass against
 * the broken constant on any dev checkout the moment somebody made `dev` the expected answer. It
 * asserts the constant names the package THIS REPOSITORY declares, which is the property that was
 * false: `siteation/m2-nebula` is not the name in any manifest here.
 *
 * IT USED TO ASK COMPOSER, AND THAT MADE IT A TEST ABOUT THE MACHINE. `InstalledVersions` answers
 * about the install the suite happens to run in, so both assertions below failed on CI's Magento
 * root, which has no Nebula package at all, and passed on every developer box. Read as a product
 * defect that reading says the admin footer reports `dev`; measured on 2026-09-18 the constant is
 * exactly `composer.json`'s own `name` and the package resolves at 1.0.0-rc2 wherever Nebula is
 * installed, which is everywhere the admin can run. The manifests are the
 * oracle now, so the tests measure the code in any environment.
 */
class ShopInfoPackageNameTest extends TestCase
{
    private function nebulaPackage(): string
    {
        $reflection = new \ReflectionClass(ShopInfo::class);

        return (string) $reflection->getConstant('NEBULA_PACKAGE');
    }

    public function testTheNebulaPackageConstantNamesThePackageThisRepositoryDeclares(): void
    {
        $package = $this->nebulaPackage();
        $declared = $this->manifest(self::repositoryRoot() . '/composer.json')['name'] ?? null;

        $this->assertSame(
            $declared,
            $package,
            sprintf(
                'ShopInfo::NEBULA_PACKAGE is "%s" and this repository declares "%s". Both the '
                . 'version lookup and its fallback resolve through this constant, so a wrong value '
                . 'here makes the admin footer report "dev" rather than erroring.',
                $package,
                (string) $declared
            )
        );
    }

    /** The repository root, two levels above this test's package directory (src/<package>). */
    private static function repositoryRoot(): string
    {
        return dirname(__DIR__, 5);
    }

    /**
     * @return array<string, mixed>
     */
    private function manifest(string $path): array
    {
        $this->assertFileExists($path);
        $data = json_decode((string) file_get_contents($path), true);
        $this->assertIsArray($data);

        return $data;
    }

    /**
     * A repository name has no vendor Composer recognises. This states the distinction that was
     * confused rather than restating the value, so renaming the repository again cannot revive it.
     */
    private function versionAnchor(): string
    {
        $reflection = new \ReflectionClass(ShopInfo::class);

        return (string) $reflection->getConstant('NEBULA_VERSION_ANCHOR');
    }

    public function testTheConstantIsAPackageNameRatherThanARepositoryName(): void
    {
        $package = $this->nebulaPackage();

        $this->assertStringNotContainsString(
            'm2-nebula',
            $package,
            'ShopInfo::NEBULA_PACKAGE names the git repository rather than the Composer package.'
        );
        $this->assertMatchesRegularExpression('#^[a-z0-9-]+/[a-z0-9-]+$#', $package);
    }

    /**
     * The release metadata supplies the footer fallback when a development install reports a
     * branch version. Composer release versions themselves are inferred from immutable Git tags.
     */
    public function testThePackageManifestDeclaresTheReleaseFallback(): void
    {
        // The ANCHOR, not the metapackage. `nebula/admin` ships no files as of
        // 2026-08-18, so Composer has no install path to give for it, and this test caught the
        // footer's manifest fallback breaking within a minute of the conversion.
        //
        // Found from the repository rather than from `InstalledVersions::getInstallPath()`: the
        // anchor is a module of THIS repository, so its manifest is on disk whether or not the
        // suite is running inside an install that has Nebula.
        $manifest = self::repositoryRoot() . '/src/module-nebula-theme/composer.json';
        $data = $this->manifest($manifest);
        $this->assertSame(
            $this->versionAnchor(),
            $data['name'] ?? null,
            'The anchor constant and the module manifest this test reads have drifted apart.'
        );

        $data = json_decode((string) file_get_contents($manifest), true);
        $this->assertIsArray($data);
        $this->assertSame('1.6.0', $data['extra']['nebula-release'] ?? null);

        // Until #357 this asserted the OPPOSITE — that no manifest declares a `version` at all,
        // because Packagist infers one from the VCS tag. The rename (#339) dropped the versions
        // and nothing under a path repository could resolve `^1.0` any more (#351), so the policy
        // changed rather than the manifests: versions are declared, and a release run checks each
        // one against the tag it is cutting. Absence is now the defect, so that is what this
        // asserts.
        $this->assertArrayHasKey(
            'version',
            $data,
            'A path install resolves `^1.0` only from a declared version.'
        );
        $this->assertStringStartsWith(
            (string) $data['extra']['nebula-release'],
            (string) $data['version'],
            'The declared version left the release series named in extra.nebula-release.'
        );
    }

    /**
     * The set agrees on one version.
     *
     * `check-release.py` compares each manifest against the tag a release is cutting, which can
     * only run in release context. The property it cannot check on an ordinary commit is that the
     * manifests agree with EACH OTHER — and a set that has drifted apart cannot match any single
     * tag later, so the failure would surface at the worst moment. The metapackage requires every
     * member at `^1.0`, so one straggler on an older line is enough to make the set unresolvable.
     */
    public function testEveryPackageManifestDeclaresTheSameVersion(): void
    {
        $root = self::repositoryRoot();
        // nebula-admin-skins and module-nebula-ui-bridge also live in src/, but they were
        // standalone repositories until the consolidation, are not members of nebula/admin and
        // have not joined its version line (see RELEASE.md, "Optional packages").
        $manifests = array_merge(
            [$root . '/composer.json'],
            array_filter(
                glob($root . '/src/*/composer.json') ?: [],
                static fn (string $path): bool => !in_array(
                    basename(dirname($path)),
                    ['nebula-admin-skins', 'module-nebula-ui-bridge'],
                    true
                )
            )
        );

        // A wrong glob that matched nothing would make every assertion below vacuous.
        $this->assertGreaterThan(20, count($manifests), 'The manifest sweep found almost nothing.');

        $versions = [];
        foreach ($manifests as $path) {
            $data = json_decode((string) file_get_contents($path), true);
            $this->assertIsArray($data, $path . ' is not readable as JSON.');
            $versions[substr($path, strlen($root) + 1)] = $data['version'] ?? null;
        }

        $undeclared = array_keys($versions, null, true);
        $this->assertSame([], $undeclared, 'Manifests declaring no version: ' . implode(', ', $undeclared));

        $distinct = array_unique(array_values($versions));
        $this->assertCount(
            1,
            $distinct,
            'The manifests disagree on version: ' . implode(', ', $distinct)
        );
    }
}
