<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendNewsletter;

/** Tabs of the module configuration */
class ConfigTabsTest extends TestCase
{
    public function testEverySettingIsOnATab(): void
    {
        $modules = $GLOBALS['fnlTestWire']->modules;
        $form = $modules->get('InputfieldForm');
        $modules->get('FrontendNewsletter')->getModuleConfigInputfields($form);
        $tabs = [];
        foreach ($form->children() as $tab) {
            $this->assertStringContainsString('FnlCfgTab ', $tab->attr('class') . ' ');
            $tabs[$tab->attr('id')] = array_filter(array_map(fn($field): string => (string)$field->attr('name'), $tab->getAll()->getArray()));
        }
        $this->assertSame(['registration', 'mails', 'welcome', 'links', 'sending', 'privacy'], array_map(fn(string $id): string => substr($id, 10), array_keys($tabs)));
        $this->assertSame(['newsletterPage', 'browserLink', 'selfService'], array_values($tabs['FnlCfgTab_links']));

        $names = array_merge(...array_values($tabs));
        $this->assertSame($names, array_unique($names));
        // the module sets these itself
        $this->assertSame([], array_values(array_diff(array_keys(FrontendNewsletter::getDefaultConfig()), $names, ['roleId', 'schemaVersion', 'secretKey'])));
    }
}
