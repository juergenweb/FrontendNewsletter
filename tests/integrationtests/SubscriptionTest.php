<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use FrontendNewsletter\Rules;
use FrontendNewsletter\SubscriberRepository as Repository;
use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendNewsletter;
use ProcessWire\HookEvent;

class SubscriptionTest extends TestCase
{
    private const EMAIL = 'fnl-test@example.com';

    private FrontendNewsletter $module;
    private Repository $repository;
    private int $list;
    private array $mails = [];
    private bool $mailWorks = true;
    private string $hookId = '';

    protected function setUp(): void
    {
        $this->module = $GLOBALS['fnlTestWire']->modules->get('FrontendNewsletter');
        $this->repository = $this->module->subscribers();
        $this->list = $this->repository->addList('fnl-test');
        $this->hookId = (string)$this->module->addHookBefore('sendConfirmationMail', function (HookEvent $event): void {
            $this->mails[] = ['to' => $event->arguments(0)['email'], 'url' => $event->arguments(1)];
            $event->replace = true;
            $event->return = $this->mailWorks;
        });
    }

    protected function tearDown(): void
    {
        $this->module->removeHook($this->hookId);
        $database = $GLOBALS['fnlTestWire']->database;
        $database->exec('DELETE FROM `' . Repository::TABLE_SUBSCRIPTIONS . '` WHERE `list_id` = ' . $this->list);
        $database->exec('DELETE FROM `' . Repository::TABLE_LISTS . '` WHERE `id` = ' . $this->list);
        $database->exec('DELETE FROM `' . Repository::TABLE_SUBSCRIBERS . "` WHERE `email` LIKE 'fnl-test%@example.com'");
    }

    private function token(int $mail = 0): string
    {
        return substr(strrchr(strtok($this->mails[$mail]['url'], '#'), '='), 1);
    }

    private function subscriptionStatus(): ?string
    {
        return $this->repository->findByEmail($this->list, self::EMAIL)['status'] ?? null;
    }

    public function testRegistrationIsPendingUntilItIsConfirmed(): void
    {
        $this->assertTrue($this->module->subscribe(['email' => 'FNL-Test@example.com', 'firstname' => 'Max'], $this->list));
        $this->assertSame(Repository::STATUS_PENDING, $this->subscriptionStatus());
        $this->assertSame(self::EMAIL, $this->mails[0]['to']);
        $hash = Rules::hashToken($this->token());
        $this->assertTrue($this->module->confirmSubscription($hash));
        $this->assertSame(Repository::STATUS_ACTIVE, $this->subscriptionStatus());
        $this->assertFalse($this->module->confirmSubscription($hash), 'a link works once');
    }

    public function testInvalidAddressAndUnknownListAreRefused(): void
    {
        $this->assertFalse($this->module->subscribe(['email' => 'no address'], $this->list));
        $this->assertFalse($this->module->subscribe(['email' => self::EMAIL], 999999));
        $this->assertSame([], $this->mails);
    }

    public function testActiveSubscribersGetNoEmailAndStayUnchanged(): void
    {
        $this->module->subscribe(['email' => self::EMAIL, 'firstname' => 'Max'], $this->list);
        $this->module->confirmSubscription(Rules::hashToken($this->token()));
        $this->assertTrue($this->module->subscribe(['email' => self::EMAIL, 'firstname' => 'Other'], $this->list));
        $this->assertCount(1, $this->mails);
        $this->assertSame('Max', $this->repository->findByEmail($this->list, self::EMAIL)['firstname']);
    }

    public function testNoSecondEmailWithinAFewMinutes(): void
    {
        $this->module->subscribe(['email' => self::EMAIL], $this->list);
        $this->module->subscribe(['email' => self::EMAIL], $this->list);
        $this->assertCount(1, $this->mails);
    }

    public function testAfterAFailedEmailTheNextTrySendsAgain(): void
    {
        $this->mailWorks = false;
        $this->assertFalse($this->module->subscribe(['email' => self::EMAIL], $this->list));
        $this->mailWorks = true;
        $this->assertTrue($this->module->subscribe(['email' => self::EMAIL], $this->list));
        $this->assertCount(2, $this->mails);
    }

    public function testUnsubscribeAndSubscribeAgain(): void
    {
        $this->module->subscribe(['email' => self::EMAIL], $this->list);
        $this->module->confirmSubscription(Rules::hashToken($this->token()));
        $id = (int)$this->repository->findByEmail($this->list, self::EMAIL)['id'];
        $this->assertTrue($this->module->unsubscribe($id));
        $this->assertFalse($this->module->unsubscribe($id));
        $this->module->subscribe(['email' => self::EMAIL], $this->list);
        $this->assertSame(Repository::STATUS_PENDING, $this->subscriptionStatus(), 'needs a new confirmation');
        $this->assertCount(2, $this->mails);
    }

    public function testOneSubscriberCanHaveSeveralLists(): void
    {
        $default = $this->repository->defaultListId();
        $this->assertNotSame($default, $this->list);
        $this->module->subscribe(['email' => self::EMAIL], $this->list);
        $this->assertNull($this->repository->findByEmail($default, self::EMAIL));
        $this->assertSame(['pending' => 1, 'active' => 0, 'unsubscribed' => 0], $this->repository->countByStatus($this->list));
    }

    private function storedEmails(): array
    {
        return $GLOBALS['fnlTestWire']->database->query('SELECT `email` FROM `' . Repository::TABLE_SUBSCRIBERS . "`
            WHERE `email` LIKE 'fnl-test%' ORDER BY `email`")->fetchAll(\PDO::FETCH_COLUMN);
    }

    /** All tests of the deletion look from the past, so that no other data of the installation is touched */
    public function testOnlyActiveSubscribersStayPermanently(): void
    {
        $now = strtotime('2001-01-01 12:00:00');
        $emails = ['active' => 'fnl-test-active@example.com', 'pending' => 'fnl-test-pending@example.com', 'gone' => 'fnl-test-gone@example.com'];
        foreach ($emails as $key => $email) {
            [, $hash] = Rules::createToken();
            $row = $this->repository->register($this->list, ['email' => $email, 'firstname' => 'Max'], $hash, 0, $now);
            if ($key !== 'pending') {
                $this->repository->confirm($hash, $now);
            }
            if ($key === 'gone') {
                $this->repository->unsubscribe((int)$row['id'], $now);
            }
        }
        $pending = $this->module->getDeleteDays('pendingDays') * 86400;
        $unsubscribed = $this->module->getDeleteDays('unsubscribedDays') * 86400;

        $this->assertSame(['pending' => 0, 'unsubscribed' => 0], $this->module->deleteExpired($now + min($pending, $unsubscribed)));
        $this->assertCount(3, $this->storedEmails(), 'nothing is deleted before the end of the periods');
        $this->module->deleteExpired($now + max($pending, $unsubscribed) + 1);
        $this->assertSame([$emails['active']], $this->storedEmails());
    }

    public function testNamesAreRemovedAtOnceWhenSomebodyUnsubscribes(): void
    {
        $this->module->subscribe(['email' => self::EMAIL, 'firstname' => 'Max', 'lastname' => 'Test'], $this->list);
        $row = $this->repository->findByEmail($this->list, self::EMAIL);
        $this->module->unsubscribe((int)$row['id']);
        $row = $this->repository->findByEmail($this->list, self::EMAIL);
        $this->assertSame(['', ''], [$row['firstname'], $row['lastname']]);
    }

    public function testTheDataStaysWhileAnotherListIsActive(): void
    {
        $now = strtotime('2001-01-01 12:00:00');
        $ids = [];
        foreach ([$this->list, $this->repository->defaultListId()] as $list) {
            [, $hash] = Rules::createToken();
            $ids[] = (int)$this->repository->register($list, ['email' => self::EMAIL, 'firstname' => 'Max'], $hash, 0, $now)['id'];
            $this->repository->confirm($hash, $now);
        }
        $this->repository->unsubscribe($ids[0], $now);
        $this->assertSame(1, $this->repository->deleteUnsubscribed($now + 1));
        $this->repository->deleteOrphans($now + 7200);
        $this->assertNull($this->repository->find($ids[0]));
        $this->assertSame('Max', $this->repository->find($ids[1])['firstname']);
        $GLOBALS['fnlTestWire']->database->exec('DELETE FROM `' . Repository::TABLE_SUBSCRIPTIONS . '` WHERE `id` = ' . $ids[1]);
    }

    public function testThePeriodsCannotBeSwitchedOff(): void
    {
        $before = $this->module->get('unsubscribedDays');
        try {
            $this->module->set('unsubscribedDays', 0);
            $this->assertSame(30, $this->module->getDeleteDays('unsubscribedDays'));
            $this->module->set('unsubscribedDays', 9999);
            $this->assertSame(FrontendNewsletter::MAX_DELETE_DAYS, $this->module->getDeleteDays('unsubscribedDays'));
        } finally {
            $this->module->set('unsubscribedDays', $before);
        }
    }
}
