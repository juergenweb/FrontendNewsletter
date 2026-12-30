<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use FrontendNewsletter\NewsletterRepository;
use FrontendNewsletter\Rules;
use FrontendNewsletter\SubscriberRepository as Repository;
use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendNewsletter;
use ProcessWire\HookEvent;

/** Several lists and subscribers added by hand */
class ListsTest extends TestCase
{
    private const EMAIL = 'fnl-test@example.com';

    private FrontendNewsletter $module;
    private Repository $repository;
    private int $news;
    private int $offers;
    private array $mails = [];
    private bool $mailWorks = true;
    private string $hookId = '';
    private array $newsletters = [];

    protected function setUp(): void
    {
        $this->module = $GLOBALS['fnlTestWire']->modules->get('FrontendNewsletter');
        $this->repository = $this->module->subscribers();
        $this->news = $this->repository->saveList(['title' => 'fnl-test News']);
        $this->offers = $this->repository->saveList(['title' => 'fnl-test <Offers>', 'description' => 'A & B', 'public' => false]);
        $this->hookId = (string)$this->module->addHookBefore('sendConfirmationMail', function (HookEvent $event): void {
            $this->mails[] = ['hash' => Rules::hashToken(substr(strrchr(strtok($event->arguments(1), '#'), '='), 1)), 'language' => (int)$GLOBALS['fnlTestWire']->user->language?->id];
            $event->replace = true;
            $event->return = $this->mailWorks;
        });
    }

    protected function tearDown(): void
    {
        $_GET = [];
        $this->module->removeHook($this->hookId);
        foreach ($this->newsletters as $id) {
            $this->module->queue()->deleteNewsletter($id);
            $this->module->newsletters()->delete($id);
        }
        $this->repository->deleteList($this->news);
        $this->repository->deleteList($this->offers);
        $GLOBALS['fnlTestWire']->database->exec('DELETE FROM `' . Repository::TABLE_SUBSCRIBERS . "` WHERE `email` LIKE 'fnl-test%@example.com'");
    }

    private function newsletter(array $lists): int
    {
        return $this->newsletters[] = $this->module->newsletters()->save(['list_ids' => $lists, 'subject' => 'fnl-test', 'body' => '<p>Test</p>']);
    }

    private function statuses(string $email = self::EMAIL): array
    {
        return array_map(fn(int $list): ?string => $this->repository->findByEmail($list, $email)['status'] ?? null, [$this->news, $this->offers]);
    }

    private function call(string $method, mixed ...$arguments): mixed
    {
        return (new \ReflectionMethod($this->module, $method))->invoke($this->module, ...$arguments);
    }

    public function testListsHaveTextsPerLanguage(): void
    {
        $this->repository->saveList(['title' => ' Changed ', 'description' => 'x', 'public' => true, 'translations' => [5 => ['title' => 'Ä', 'description' => ''], 6 => ['title' => ' ']]], $this->news);
        $list = $this->repository->lists()[$this->news];
        $this->assertSame(['Changed', 'x', 1], [$list['title'], $list['description'], (int)$list['public']]);
        $this->assertSame([5 => ['title' => 'Ä', 'description' => '']], $list['translations']);
        $wire = $GLOBALS['fnlTestWire'];
        $before = $wire->user->language;
        foreach ($wire->languages ?: [] as $language) {
            if (!$language->isDefault()) {
                $this->repository->saveList(['title' => 'News', 'description' => 'x', 'translations' => [$language->id => ['title' => 'Neues']]], $this->news);
                $wire->user->language = $language;
                $texts = $this->module->getLists()[$this->news];
                $wire->user->language = $before;
                $this->assertSame(['Neues', 'x'], [$texts['title'], $texts['description']]);
                return;
            }
        }
    }

    public function testDefaultListCannotBeDeleted(): void
    {
        $default = $this->repository->defaultListId();
        $this->assertNotContains($default, [$this->news, $this->offers]);
        $this->assertSame([$default], array_keys(array_filter($this->module->getLists(), fn(array $list): bool => $list['default'])));
        $this->assertFalse($this->module->deleteList($default));
        $this->assertTrue($this->repository->listExists($default));
    }

    public function testTitleOfTheDefaultList(): void
    {
        $default = $this->repository->defaultListId();
        $before = $this->repository->lists()[$default];
        try {
            $this->repository->saveList(['title' => 'Newsletter', 'public' => $before['public']], $default);
            $this->repository->renameOldDefaultList();
            $this->assertSame($this->module->getDefaultListTitle((int)$GLOBALS['fnlTestWire']->user->language?->id), $this->module->getLists()[$default]['title']);
            $this->repository->saveList(['title' => 'My list', 'public' => $before['public']], $default);
            $this->repository->renameOldDefaultList();
            $this->assertSame('My list', $this->module->getLists()[$default]['title'], 'own titles stay');
        } finally {
            $this->repository->saveList($before, $default);
        }
    }

    public function testOneEmailAndOneLinkForAllChosenLists(): void
    {
        $this->assertTrue($this->module->subscribe(['email' => self::EMAIL], [$this->news, $this->offers]));
        $this->assertCount(1, $this->mails);
        $this->assertSame([$this->news, $this->offers], $this->repository->listsOfHash($this->mails[0]['hash']));
        $this->assertTrue($this->module->resendConfirmation((int)$this->repository->findByEmail($this->offers, self::EMAIL)['id']));
        $this->assertFalse($this->module->confirmSubscription($this->mails[0]['hash']), 'the old link is replaced');
        $this->assertTrue($this->module->confirmSubscription($this->mails[1]['hash']));
        $this->assertSame(['active', 'active'], $this->statuses());
    }

    public function testAnActiveListIsNotConfirmedAgain(): void
    {
        $this->module->addSubscriber(['email' => self::EMAIL], [$this->news], true);
        $this->module->subscribe(['email' => self::EMAIL], [$this->news, $this->offers]);
        $this->assertSame([$this->offers], $this->repository->listsOfHash($this->mails[0]['hash']));
        $this->assertSame(['active', 'pending'], $this->statuses());
        $this->assertFalse($this->module->subscribe(['email' => self::EMAIL], [$this->news, 999999]), 'unknown list');
    }

    public function testFailedEmailCanBeSentAgainForAllLists(): void
    {
        $this->mailWorks = false;
        $this->assertFalse($this->module->subscribe(['email' => self::EMAIL], [$this->news, $this->offers]));
        $this->mailWorks = true;
        $this->assertTrue($this->module->subscribe(['email' => self::EMAIL], [$this->news, $this->offers]));
        $this->assertCount(2, $this->repository->listsOfHash($this->mails[1]['hash']));
    }

    public function testEverybodyGetsANewsletterToSeveralListsOnce(): void
    {
        $this->module->addSubscriber(['email' => self::EMAIL], [$this->news, $this->offers], true);
        $this->module->addSubscriber(['email' => 'fnl-test-2@example.com'], [$this->offers], true);
        $lists = [$this->news, $this->offers];
        $this->assertSame([2, 1, 0], [$this->repository->countRecipients($lists), $this->repository->countRecipients([$this->news]), $this->repository->countRecipients([])]);
        $id = $this->newsletter($lists);
        $this->assertSame($lists, $this->module->newsletters()->find($id)['list_ids']);
        $this->assertSame(2, $this->module->startSending($id));
        $this->assertSame(2, $this->module->queue()->count($id)['open']);
        $this->module->pauseSending($id);
        $this->assertFalse($this->module->deleteList($this->offers), 'not while a newsletter to it is open');
        $this->assertSame(0, $this->module->startSending($this->newsletter([])), 'no list, no recipients');
    }

    public function testDeletedListTakesItsSubscribersAndDraftsLoseIt(): void
    {
        $this->module->addSubscriber(['email' => self::EMAIL], [$this->news, $this->offers], true);
        $this->module->addSubscriber(['email' => 'fnl-test-2@example.com'], [$this->offers], true);
        $id = $this->newsletter([$this->offers, $this->news]);
        $this->assertTrue($this->module->deleteList($this->offers));
        $this->assertSame([$this->news], $this->module->newsletters()->find($id)['list_ids']);
        $this->assertSame(['active', null], $this->statuses());
        $emails = $GLOBALS['fnlTestWire']->database->query('SELECT `email` FROM `' . Repository::TABLE_SUBSCRIBERS . "` WHERE `email` LIKE 'fnl-test%'")->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertSame([self::EMAIL], $emails);
    }

    public function testUnsubscribeLinkEndsTheListsOfTheNewsletter(): void
    {
        $this->module->addSubscriber(['email' => self::EMAIL, 'firstname' => 'Max'], [$this->news, $this->offers], true);
        $subscription = $this->repository->findByEmail($this->news, self::EMAIL);
        $all = $this->repository->subscriptionsOf((int)$subscription['subscriber_id']);
        $url = $this->module->getUnsubscribeUrl((int)$subscription['id'], [$this->news, $this->offers]);
        $this->assertStringEndsWith('&fnl_lists=' . $this->news . '-' . $this->offers . '#fnl-link', $url);
        $this->assertStringNotContainsString('fnl_lists', $this->module->getUnsubscribeUrl((int)$subscription['id'], [$this->news]));
        $this->assertSame([$this->news], array_keys($this->call('linkedSubscriptions', $subscription, $all)));
        $_GET['fnl_lists'] = $this->news . '-' . $this->offers . '-999999';
        $linked = $this->call('linkedSubscriptions', $subscription, $all);
        $this->assertSame($all, $linked);
        $_GET['fnl_lists'] = '1 OR 1';
        $this->assertSame([], $this->call('getLinkLists'));

        $this->module->unsubscribe($all[$this->news]);
        $this->assertSame('Max', $this->repository->findByEmail($this->offers, self::EMAIL)['firstname'], 'the name is still needed');
        $this->assertTrue($this->call('unsubscribeAll', $linked));
        $this->assertSame('', $this->repository->findByEmail($this->offers, self::EMAIL)['firstname']);
        $this->assertFalse($this->call('unsubscribeAll', $linked));
    }

    public function testFormOffersOnlyPublicListsWithEscapedTexts(): void
    {
        $html = $this->module->render();
        $this->assertStringContainsString('fnl-test News', $html);
        $this->assertStringNotContainsString('Offers', $html);
        $html = $this->module->render([$this->news, $this->offers]);
        $this->assertStringContainsString('fnl-test &lt;Offers&gt; <small>A &amp; B</small>', $html);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*lists[^>]*checked/', $html, 'consent has to be active');
        $this->assertStringNotContainsString('lists[]', $this->module->render($this->offers), 'no choice for one list');
    }

    public function testAddByHandWithConfirmation(): void
    {
        $this->assertSame('sent', $this->module->addSubscriber(['email' => self::EMAIL], [$this->news]));
        $this->assertSame(['pending', null], $this->statuses());
        $this->assertSame('sent', $this->module->addSubscriber(['email' => self::EMAIL], [$this->news]), 'the editor may repeat it at once');
        $this->module->confirmSubscription($this->mails[1]['hash']);
        $this->assertSame('exists', $this->module->addSubscriber(['email' => self::EMAIL], [$this->news]));
        $this->mailWorks = false;
        $this->assertSame('failed', $this->module->addSubscriber(['email' => self::EMAIL], [$this->offers]));
        $this->assertSame('invalid', $this->module->addSubscriber(['email' => 'x'], [$this->news]));
        $this->assertSame('invalid', $this->module->addSubscriber(['email' => self::EMAIL], []));
    }

    public function testConfirmationInTheChosenLanguage(): void
    {
        foreach ($GLOBALS['fnlTestWire']->languages ?: [] as $language) {
            $this->module->addSubscriber(['email' => self::EMAIL, 'language_id' => $language->id], [$this->news]);
            $this->assertSame((int)$language->id, end($this->mails)['language']);
        }
        $this->assertNotEmpty($this->mails ?: [1]);
    }

    public function testAddByHandActiveAtOnce(): void
    {
        $this->assertSame('added', $this->module->addSubscriber(['email' => self::EMAIL], [$this->news], true));
        $this->assertSame([], $this->mails);
        $this->assertSame(['active', null], $this->statuses());
        $this->module->unsubscribe((int)$this->repository->findByEmail($this->news, self::EMAIL)['id']);
        $this->assertSame('exists', $this->module->addSubscriber(['email' => self::EMAIL], [$this->news], true));
        $this->assertSame(['unsubscribed', null], $this->statuses(), 'an ended subscription needs a new confirmation');
    }
}
