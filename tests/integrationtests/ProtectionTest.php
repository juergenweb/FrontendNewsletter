<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use FrontendNewsletter\LimitRepository;
use FrontendNewsletter\Rules;
use FrontendNewsletter\SubscriberRepository as Repository;
use FrontendNewsletter\SubscribeForm;
use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendNewsletter;
use ProcessWire\HookEvent;
use ProcessWire\Page;

/** Protection of the registration form against misuse */
class ProtectionTest extends TestCase
{
    private FrontendNewsletter $module;
    private int $list;
    private array $mails = [];
    private string $hookId = '';

    protected function setUp(): void
    {
        $GLOBALS['fnlTestLimits'] = true;
        $this->module = $GLOBALS['fnlTestWire']->modules->get('FrontendNewsletter');
        $this->list = $this->module->subscribers()->addList('fnl-test');
        $this->hookId = (string)$this->module->addHookBefore('sendConfirmationMail', function (HookEvent $event): void {
            $this->mails[] = $event->arguments(0) + ['url' => $event->arguments(1)];
            $event->replace = true;
            $event->return = true;
        });
    }

    protected function tearDown(): void
    {
        $GLOBALS['fnlTestLimits'] = false;
        $this->module->removeHook($this->hookId);
        $this->module->set('nameFields', '');
        $this->module->subscribers()->deleteList($this->list);
        foreach (['fnl-test-limit@example.com', 'fnl-test-active@example.com', 'fnl-test-name@example.com', 'fnl-test-old@example.com'] as $email) {
            $this->limit('mailbox', $email);
        }
    }

    /** Forget a counter */
    private function limit(string $type, string $value): void
    {
        $code = (new \ReflectionMethod($this->module, 'limitCode'))->invoke($this->module, $type, $value);
        $GLOBALS['fnlTestWire']->database->prepare('DELETE FROM `' . LimitRepository::TABLE . '` WHERE `code` = ?')->execute([$code]);
    }

    public function testCounter(): void
    {
        $limits = $this->module->limits();
        $code = hash('sha256', 'fnl-test' . random_int(0, PHP_INT_MAX));
        $now = time();
        $this->assertSame([true, true, false], [$limits->take($code, 2, 60, $now), $limits->take($code, 2, 60, $now), $limits->take($code, 2, 60, $now + 59)]);
        $limits->giveBack($code);
        $limits->giveBack($code);
        $this->assertTrue($limits->take($code, 2, 60, $now + 59));
        $this->assertTrue($limits->take($code, 1, 60, $now + 60), 'a new period');
        $limits->deleteExpired($now + 200);
    }

    public function testVariantsOfAMailboxShareOneLimit(): void
    {
        for ($i = 1; $i <= 8; $i++) {
            $this->assertTrue($this->module->subscribe(['email' => "fnl-test-limit+$i@example.com"], $this->list), 'the answer is always the same');
        }
        $this->assertCount(FrontendNewsletter::MAX_MAILS_PER_MAILBOX, $this->mails);
        $this->assertNull($this->module->subscribers()->findByEmail($this->list, 'fnl-test-limit+8@example.com'), 'nothing is stored');
        $this->assertSame(FrontendNewsletter::RESULT_SENT, $this->module->addSubscriber(['email' => 'fnl-test-limit+9@example.com'], [$this->list]), 'no limit for editors');
    }

    public function testOnlyEmailsCount(): void
    {
        $this->module->addSubscriber(['email' => 'fnl-test-active@example.com'], [$this->list], true);
        for ($i = 0; $i < 10; $i++) {
            $this->module->subscribe(['email' => 'fnl-test-active@example.com'], $this->list);
        }
        $this->assertCount(0, $this->mails);
        $this->module->subscribe(['email' => 'fnl-test-active+new@example.com'], $this->list);
        $this->assertCount(1, $this->mails);
        $this->limit('mailbox', 'fnl-test-active@example.com');
    }

    public function testNoWebAddressInTheConfirmationEmail(): void
    {
        $this->module->subscribe(['email' => 'fnl-test-name@example.com', 'firstname' => 'jetzt auf www.example.org', 'lastname' => 'Dr.Max'], $this->list);
        $this->assertSame(['', 'Dr. Max'], [$this->mails[0]['firstname'], $this->mails[0]['lastname']]);
    }

    public function testConfirmationLinkEndsWithThePeriod(): void
    {
        $days = $this->module->getDeleteDays('pendingDays');
        foreach ([1 => false, -1 => true] as $offset => $valid) {
            [, $hash] = Rules::createToken();
            $this->module->subscribers()->register([$this->list], ['email' => 'fnl-test-old@example.com'], $hash, 0, time() - $days * 86400 - $offset * 60);
            $this->assertSame($valid, $this->module->confirmSubscription($hash));
        }
        $this->assertSame(Repository::STATUS_ACTIVE, $this->module->subscribers()->findByEmail($this->list, 'fnl-test-old@example.com')['status']);
    }

    public function testNoUserDataOnCachedPages(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        $before = [$wire->page, $wire->user];
        $page = $wire->pages->get(1);
        $settings = [$page->template->cache_time, $page->template->useCacheForUsers];
        $wire->wire('page', $page);
        $wire->users->setCurrentUser($wire->users->get($wire->config->superUserPageID));
        require_once dirname(__DIR__, 2) . '/src/SubscribeForm.php';
        try {
            $email = (string)$wire->user->email;
            $this->assertNotSame('', $email);
            foreach ([[0, 1, true], [3600, 0, true], [3600, 1, false]] as [$time, $users, $filled]) {
                [$page->template->cache_time, $page->template->useCacheForUsers] = [$time, $users]; // not saved
                $html = (new SubscribeForm($this->module, [$this->list], 'fnl-test'))->render();
                $this->assertSame($filled, str_contains($html, $email));
            }
        } finally {
            [$page->template->cache_time, $page->template->useCacheForUsers] = $settings;
            $wire->wire('page', $before[0]);
            $wire->users->setCurrentUser($before[1]);
        }
    }

    public function testDomainsOfTheWebsite(): void
    {
        $config = $GLOBALS['fnlTestWire']->config;
        $before = $config->httpHosts;
        try {
            $config->httpHosts = [];
            $this->assertTrue($this->module->isHostUnchecked());
            $config->httpHosts = ['www.example.com'];
            $this->assertFalse($this->module->isHostUnchecked());
        } finally {
            $config->httpHosts = $before;
        }
    }
}
