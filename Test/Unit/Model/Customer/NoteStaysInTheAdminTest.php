<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Customer;

use PHPUnit\Framework\TestCase;

/**
 * The note is for staff. Its service is bound in the admin area alone, so a storefront or web API class
 * that asks for it cannot be built.
 */
class NoteStaysInTheAdminTest extends TestCase
{
    private const MODULE = __DIR__ . '/../../../..';

    public function testTheServiceIsBoundInTheAdminAreaOnly(): void
    {
        $bound = [];
        foreach (array_merge(glob(self::MODULE . '/etc/di.xml'), glob(self::MODULE . '/etc/*/di.xml')) as $file) {
            if (str_contains((string) file_get_contents($file), 'CustomerNoteManagerInterface')) {
                $bound[] = basename(dirname($file));
            }
        }

        self::assertSame(['adminhtml'], $bound);
    }

    public function testNoWebApiOrGraphQlSchemaNamesTheNote(): void
    {
        $schemas = array_merge(
            glob(self::MODULE . '/etc/{webapi,extension_attributes}.xml', GLOB_BRACE),
            glob(self::MODULE . '/etc/schema.graphqls')
        );

        foreach ($schemas as $file) {
            self::assertStringNotContainsStringIgnoringCase('customer_note', (string) file_get_contents($file));
            self::assertStringNotContainsStringIgnoringCase('CustomerNote', (string) file_get_contents($file));
        }
        self::assertStringNotContainsString(
            'nebula_customer_note',
            implode('', array_map('file_get_contents', glob(self::MODULE . '/Setup/Patch/Data/*.php')))
        );
    }
}
