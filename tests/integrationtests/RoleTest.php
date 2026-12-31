<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendNewsletter;
use ProcessWire\ProcessFrontendNewsletter;
use ProcessWire\User;

/** Only superusers and users with the role of the module have access. Users and roles are not saved. */
class RoleTest extends TestCase
{
    private FrontendNewsletter $module;
    private mixed $wire;

    protected function setUp(): void
    {
        $this->wire = $GLOBALS['fnlTestWire'];
        $this->module = $this->wire->modules->get('FrontendNewsletter');
        if (!$this->wire->roles->get(FrontendNewsletter::ROLE)->id) {
            $this->markTestSkipped('The role was deleted.');
        }
    }

    private function user(string ...$roles): User
    {
        $user = $this->wire->wire(new User());
        foreach ($roles as $role) {
            $user->addRole($role);
        }
        return $user;
    }

    public function testAccess(): void
    {
        require_once dirname(__DIR__, 2) . '/ProcessFrontendNewsletter.module';
        foreach ([[['guest'], false], [['guest', FrontendNewsletter::ROLE], true], [['superuser'], true]] as [$roles, $expected]) {
            $user = $this->user(...$roles);
            $this->assertSame($expected, $this->module->canUseNewsletters($user), implode(', ', $roles));
            $this->assertSame($expected, ProcessFrontendNewsletter::hasAccess(['wire' => $this->wire, 'user' => $user]));
        }
    }

    public function testThePermissionAloneIsNotEnough(): void
    {
        $role = $this->wire->roles->get('guest');
        $permission = $this->wire->permissions->get(FrontendNewsletter::PERMISSION);
        $role->permissions->add($permission);
        try {
            $user = $this->user('guest');
            $this->assertTrue($user->hasPermission(FrontendNewsletter::PERMISSION));
            $this->assertFalse($this->module->canUseNewsletters($user));
        } finally {
            $role->permissions->remove($permission);
        }
    }

    public function testDataProtectionRequestsNeedAnotherPermission(): void
    {
        $user = $this->user('guest', FrontendNewsletter::ROLE);
        $this->assertSame($user->hasPermission(FrontendNewsletter::PRIVACY_PERMISSION), $this->module->canHandlePrivacyRequests($user));
    }
}
