<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use FrontendNewsletter\NewsletterRepository;
use FrontendNewsletter\QueueRepository;
use FrontendNewsletter\SubscriberRepository;
use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendNewsletter;
use ProcessWire\HookEvent;

/**
 * Sending in batches. The emails are replaced by a hook, nothing is sent.
 */
class SendingTest extends TestCase
{
    private FrontendNewsletter $module;
    private int $list;
    private int $id;
    private string $hook;
    private array $mails = [];
    private array $failing = [];

    protected function setUp(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        $this->module = $wire->modules->get('FrontendNewsletter');
        if ($this->module->newsletters()->hasSending() || $this->module->newsletters()->due(time() + 3600)) {
            $this->markTestSkipped('A real newsletter is being sent or starts soon.');
        }
        $this->module->setArray(['batchSize' => 2, 'batchInterval' => 15, 'batchPause' => 0]);
        $this->list = $this->module->subscribers()->addList('fnl-test');
        $this->module->importSubscribers(array_map(fn($n) => ['email' => "fnl-test-$n@example.com"], range(1, 5)), $this->list);
        $this->id = $this->module->newsletters()->save(['list_ids' => [$this->list], 'subject' => 'Test', 'body' => '<p>Test</p>']);
        $this->hook = $wire->addHookBefore('WireMail::send', function (HookEvent $event): void {
            $mail = $event->object;
            $to = (string)array_key_first($mail->to);
            $ok = !in_array($to, $this->failing, true);
            if ($ok) {
                $this->mails[$to] = ['header' => $mail->header, 'html' => $mail->bodyHTML];
            }
            $event->replace = true;
            $event->return = $ok ? 1 : 0;
        }, ['priority' => 900]);
    }

    protected function tearDown(): void
    {
        if (!isset($this->id)) {
            return;
        }
        $wire = $GLOBALS['fnlTestWire'];
        $wire->removeHook($this->hook);
        $this->module->queue()->deleteNewsletter($this->id);
        $this->module->newsletters()->delete($this->id);
        $wire->database->exec('DELETE FROM `' . SubscriberRepository::TABLE_SUBSCRIPTIONS . '` WHERE `list_id` = ' . $this->list);
        $wire->database->exec('DELETE FROM `' . SubscriberRepository::TABLE_LISTS . '` WHERE `id` = ' . $this->list);
        $wire->database->exec('DELETE FROM `' . SubscriberRepository::TABLE_SUBSCRIBERS . "` WHERE `email` LIKE 'fnl-test%@example.com'");
        $wire->cache->delete(FrontendNewsletter::CACHE_LAST_BATCH);
    }

    private function newsletterStatus(): string
    {
        return $this->module->newsletters()->find($this->id)['status'];
    }

    public function testScheduledNewsletterStartsWithTheCronJob(): void
    {
        $now = time();
        $this->assertFalse($this->module->scheduleSending($this->id, $now - 60), 'only in the future');
        $this->assertTrue($this->module->scheduleSending($this->id, $now + 600));
        $this->assertFalse($this->module->scheduleSending($this->id, $now + 900), 'only drafts');
        $this->module->newsletters()->save(['subject' => 'Changed', 'body' => ''], $this->id);
        $this->assertSame('Test', $this->module->newsletters()->find($this->id)['subject'], 'cannot be changed');
        $this->assertFalse($this->module->deleteList($this->list));

        $startDue = new \ReflectionMethod($this->module, 'startDue');
        $startDue->invoke($this->module, $now + 540);
        $this->assertSame('scheduled', $this->newsletterStatus());
        $config = $GLOBALS['fnlTestWire']->config;
        $host = $config->httpHost;
        $url = $this->module->newsletters()->find($this->id)['base_url'];
        try {
            $config->httpHost = 'cron.invalid';
            $startDue->invoke($this->module, $now + 600);
        } finally {
            $config->httpHost = $host;
        }
        $newsletter = $this->module->newsletters()->find($this->id);
        $this->assertSame(['sending', 5, $url], [$newsletter['status'], (int)$newsletter['total'], $newsletter['base_url']]);
        $this->assertFalse($this->module->unscheduleSending($this->id), 'already started');
    }

    public function testCancelledScheduleAndScheduleWithoutSubscribers(): void
    {
        $now = time();
        $startDue = new \ReflectionMethod($this->module, 'startDue');
        $this->module->scheduleSending($this->id, $now + 600);
        $this->assertTrue($this->module->unscheduleSending($this->id));
        $startDue->invoke($this->module, $now + 700);
        $this->assertSame('draft', $this->newsletterStatus());
        $this->module->scheduleSending($this->id, $now + 600);
        foreach ($this->module->subscribers()->search($this->list)['rows'] as $row) {
            $this->module->unsubscribe((int)$row['id']);
        }
        $startDue->invoke($this->module, $now + 700);
        $this->assertSame('draft', $this->newsletterStatus(), 'nobody left');
    }

    public function testBrowserViewContainsNoPersonalData(): void
    {
        $this->module->set('browserLink', 'top');
        $row = $this->module->subscribers()->findByEmail($this->list, 'fnl-test-1@example.com');
        $newsletter = ['body' => '<p>Hello {firstname}, {email}!</p>'] + $this->module->newsletters()->find($this->id);
        $create = fn(array $data): string => (string)$this->module->createNewsletterMail($data, ['firstname' => 'Max'] + $row, 'https://example.com/?fnl_unsubscribe=1')->bodyHTML;
        $html = $create($newsletter);
        $this->assertSame(1, substr_count($html, 'fnl_view=' . $this->id . '-'));
        $this->assertLessThan(strpos($html, 'Hello'), strpos($html, 'fnl_view='));
        $own = $create(['body' => '<p>Hello</p>{browserlink}'] + $newsletter);
        $this->assertSame(1, substr_count($own, 'fnl_view='));
        $this->assertGreaterThan(strpos($own, 'Hello'), strpos($own, 'fnl_view='), 'at the position of the placeholder');
        $this->module->set('browserLink', '');
        $this->assertStringNotContainsString('fnl_view=', $create($newsletter));
        $this->module->set('browserLink', 'top');

        $view = $this->module->renderBrowserView($newsletter);
        $this->assertStringContainsString('Hello', $view);
        $this->assertStringContainsString('<title>Test</title>', $view);
        foreach (['Max', '@example.com', 'fnl_view', 'fnl_unsubscribe', '{'  . 'email}'] as $text) {
            $this->assertStringNotContainsString($text, strip_tags($view, '<a>'));
        }
    }

    public function testBatchesKeepTheInterval(): void
    {
        $now = time();
        $this->assertSame(5, $this->module->startSending($this->id));
        $this->assertSame(0, $this->module->startSending($this->id), 'only once');
        $this->assertSame(2, $this->module->processQueue($now, true));
        $this->assertSame(0, $this->module->processQueue($now + 14 * 60));
        $this->assertSame(2, $this->module->processQueue($now + 15 * 60));
        $this->assertSame(NewsletterRepository::STATUS_SENDING, $this->newsletterStatus());
        $this->assertSame(1, $this->module->processQueue($now + 30 * 60));
        $this->assertCount(5, $this->mails, 'everybody exactly once');
        $this->assertSame(NewsletterRepository::STATUS_SENT, $this->newsletterStatus());
        $this->assertSame(['open' => 0, 'failed' => 0], $this->module->queue()->count($this->id));
        $this->assertSame(5, (int)$this->module->newsletters()->find($this->id)['sent']);
    }

    public function testEverybodyGetsTheOwnLanguage(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        $other = 0;
        foreach ($wire->languages ?: [] as $language) {
            $other = $language->isDefault() ? $other : (int)$language->id;
        }
        if (!$other) {
            $this->markTestSkipped('Needs a website with two languages.');
        }
        $wire->database->exec('UPDATE `' . SubscriberRepository::TABLE_SUBSCRIBERS . "` SET `language_id` = $other WHERE `email` = 'fnl-test-2@example.com'");
        $this->module->newsletters()->save(['subject' => 'Test', 'body' => '<p>Test</p>', 'translations' => [$other => ['subject' => 'Neu', 'body' => '<p>Neuer Text</p>']]], $this->id);
        $this->module->startSending($this->id);
        for ($i = 0; $i < 3; $i++) {
            $this->module->processQueue(null, true);
        }
        $this->assertCount(5, $this->mails);
        $this->assertSame(['fnl-test-2@example.com'], array_keys(array_filter($this->mails, fn(array $mail): bool => str_contains($mail['html'], 'Neuer Text'))));
    }

    public function testWhoUnsubscribesInTheMeantimeGetsNothing(): void
    {
        $this->module->startSending($this->id);
        $subscribers = $this->module->subscribers();
        $subscribers->unsubscribe((int)$subscribers->findByEmail($this->list, 'fnl-test-1@example.com')['id']);
        $subscribers->delete((int)$subscribers->findByEmail($this->list, 'fnl-test-2@example.com')['id']);
        for ($i = 0; $i < 3; $i++) {
            $this->module->processQueue(null, true);
        }
        $this->assertEqualsCanonicalizing(['fnl-test-3@example.com', 'fnl-test-4@example.com', 'fnl-test-5@example.com'], array_keys($this->mails));
        $this->assertSame(NewsletterRepository::STATUS_SENT, $this->newsletterStatus());
    }

    public function testFailedEmailsAreTriedThreeTimes(): void
    {
        $this->failing = ['fnl-test-1@example.com'];
        $this->module->startSending($this->id);
        for ($i = 0; $i < 6; $i++) {
            $this->module->processQueue(null, true);
        }
        $this->assertCount(4, $this->mails);
        $this->assertSame(['open' => 0, 'failed' => 1], $this->module->queue()->count($this->id));
        $this->assertSame(NewsletterRepository::STATUS_SENT, $this->newsletterStatus());
        $this->failing = [];
        $this->assertSame(1, $this->module->retryFailed($this->id));
        $this->module->processQueue(null, true);
        $this->assertCount(5, $this->mails);
        $this->assertSame(['open' => 0, 'failed' => 0], $this->module->queue()->count($this->id));
    }

    public function testStopAndContinue(): void
    {
        $this->module->startSending($this->id);
        $this->assertFalse($this->module->deleteNewsletter($this->id), 'not while it is being sent');
        $this->assertTrue($this->module->pauseSending($this->id));
        $this->assertSame(0, $this->module->processQueue(null, true));
        $this->assertTrue($this->module->resumeSending($this->id));
        $this->assertSame(2, $this->module->processQueue(null, true));
        $this->module->pauseSending($this->id);
        $this->assertTrue($this->module->deleteNewsletter($this->id));
        $this->assertSame(['open' => 0, 'failed' => 0], $this->module->queue()->count($this->id));
    }

    public function testAnAbortedRunIsContinued(): void
    {
        $this->module->startSending($this->id);
        $row = $this->module->queue()->batch(1)[0];
        $this->assertTrue($this->module->queue()->claim((int)$row['id']));
        $this->assertFalse($this->module->queue()->claim((int)$row['id']), 'only one run gets it');
        for ($i = 0; $i < 3; $i++) {
            $this->module->processQueue(null, true);
        }
        $this->assertCount(5, $this->mails);
    }

    public function testLinksUseTheAddressFromTheStart(): void
    {
        $config = $GLOBALS['fnlTestWire']->config;
        $before = [$config->httpHost, $config->https];
        [$config->httpHost, $config->https] = ['www.example.com', true];
        $this->module->startSending($this->id);
        [$config->httpHost, $config->https] = ['', false]; // like a cron job of the server
        $this->module->processQueue(null, true);
        $this->assertSame(['', false], [$config->httpHost, $config->https]);
        [$config->httpHost, $config->https] = $before;
        $mail = reset($this->mails);
        $this->assertStringStartsWith('<https://www.example.com/', $mail['header']['List-Unsubscribe'] ?? $mail['header']['list-unsubscribe']);
        $this->assertStringContainsString('One-Click', implode(' ', $mail['header']));
        $this->assertStringContainsString('href="https://www.example.com/', $mail['html']);
    }

    public function testASentNewsletterCannotBeChanged(): void
    {
        $this->module->startSending($this->id);
        $this->module->newsletters()->save(['subject' => 'Changed', 'body' => 'x'], $this->id);
        $this->assertSame('Test', $this->module->newsletters()->find($this->id)['subject']);
    }

    public function testTheQueueContainsNoAddress(): void
    {
        $columns = $GLOBALS['fnlTestWire']->database->query('SHOW COLUMNS FROM `' . QueueRepository::TABLE . '`')->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertSame(['id', 'newsletter_id', 'subscription_id', 'status', 'attempts'], $columns);
    }
}
