<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use FrontendNewsletter\NewsletterCheck;
use FrontendNewsletter\SubscriberRepository;
use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendNewsletter;
use ProcessWire\HookEvent;

/** Check before the sending. The emails are replaced by a hook, nothing is sent. */
class NewsletterCheckTest extends TestCase
{
    private FrontendNewsletter $module;
    private int $list;
    private int $id;
    private string $hook;
    private mixed $wire;

    protected function setUp(): void
    {
        $this->wire = $GLOBALS['fnlTestWire'];
        $this->module = $this->wire->modules->get('FrontendNewsletter');
        $this->list = $this->module->subscribers()->addList('fnl-test');
        $this->module->importSubscribers([['email' => 'fnl-test-1@example.com']], $this->list);
        $this->id = $this->module->newsletters()->save(['list_ids' => [$this->list], 'subject' => 'Test', 'body' => '<p>Test</p>']);
        $this->hook = $this->wire->addHookBefore('WireMail::send', function (HookEvent $event): void {
            $event->replace = true;
            $event->return = 1;
        }, ['priority' => 900]);
    }

    protected function tearDown(): void
    {
        $this->wire->removeHook($this->hook);
        $this->module->queue()->deleteNewsletter($this->id);
        $this->module->newsletters()->delete($this->id);
        foreach ($this->module->subscribers()->search($this->list)['rows'] as $row) {
            $this->module->subscribers()->delete((int)$row['id']);
        }
        $this->wire->database->exec('DELETE FROM `' . SubscriberRepository::TABLE_LISTS . '` WHERE `id` = ' . $this->list);
    }

    private function save(array $data): void
    {
        $this->module->newsletters()->save($data + ['list_ids' => [$this->list], 'subject' => 'Test', 'body' => '<p>Test</p>'], $this->id);
    }

    /** @return string[] */
    private function texts(string $type, ?array $links = null): array
    {
        $checks = $this->module->checkNewsletter($this->module->newsletters()->find($this->id), $links);
        return array_values(array_column(array_filter($checks, fn(array $check): bool => $check['type'] === $type), 'text'));
    }

    public function testTestEmailCountsUntilTheNextChange(): void
    {
        $this->assertSame([], $this->texts(NewsletterCheck::ERROR));
        $this->assertCount(1, $before = $this->texts(NewsletterCheck::WARNING));
        $this->module->sendTestNewsletter($this->module->newsletters()->find($this->id), 'fnl-test@example.com');
        $this->assertSame([], $this->texts(NewsletterCheck::WARNING));
        $this->save([]);
        $this->assertSame([], $this->texts(NewsletterCheck::WARNING), 'saved without a change');
        $this->save(['body' => '<p>Changed</p>']);
        $this->assertCount(1, $after = $this->texts(NewsletterCheck::WARNING));
        $this->assertNotSame($before, $after);
    }

    public function testErrorsBlockTheSending(): void
    {
        $this->save(['subject' => ' ', 'body' => '<p>&nbsp;</p>']);
        $this->assertCount(2, $this->texts(NewsletterCheck::ERROR));
        $this->assertSame(0, $this->module->startSending($this->id));
        $this->assertSame('draft', $this->module->newsletters()->find($this->id)['status']);
        $this->save([]);
        $row = $this->module->subscribers()->findByEmail($this->list, 'fnl-test-1@example.com');
        $this->module->subscribers()->delete((int)$row['id']);
        $this->assertCount(1, $this->texts(NewsletterCheck::ERROR), 'no active subscribers');
    }

    public function testContentWarnings(): void
    {
        $folder = $this->wire->config->paths->files . '1/';
        is_dir($folder) || mkdir($folder);
        $file = $folder . 'fnl-test large.jpg';
        file_put_contents($file, str_repeat('x', NewsletterCheck::LARGE_IMAGE_BYTES));
        try {
            $src = $this->wire->config->urls->files . '1/fnl-test%20large.jpg';
            $this->save(['subject' => 'Hi {fistname} {pagelink}', 'link_text' => '{email}',
                'body' => '<p>{firstname} {Lastname} {unsubscribelink}</p><img src="' . $src . '"><img src="//' . $this->wire->config->httpHost . $src . '" alt="x"><img src="' . $this->wire->config->urls->files . '../config.php" alt="x">']);
            $text = implode("\n", $this->texts(NewsletterCheck::WARNING));
        } finally {
            unlink($file);
        }
        $this->assertStringContainsString('{fistname}, {pagelink}, {Lastname}, {email}', $text);
        $this->assertSame(1, preg_match_all('/^.*\b1 .*$/m', $text), 'one image without a description');
        $this->assertSame(2, substr_count($text, 'large.jpg'));
        $this->assertStringNotContainsString('config.php', $text);
    }

    public function testMissingTranslation(): void
    {
        $languages = $this->module->getLanguageTitles();
        if (count($languages) < 2) {
            $this->markTestSkipped('Needs a second language.');
        }
        $id = array_keys($languages)[1];
        $count = count($this->texts(NewsletterCheck::WARNING));
        $this->module->subscribers()->import($this->list, ['email' => 'fnl-test-2@example.com', 'language_id' => $id]);
        $this->assertCount($count + 1, $this->texts(NewsletterCheck::WARNING));
        $this->save(['translations' => [$id => ['subject' => 'T', 'body' => '<p>{typo}</p>', 'link_text' => '']]]);
        $texts = $this->texts(NewsletterCheck::WARNING);
        $this->assertCount($count + 1, $texts);
        $this->assertStringStartsWith($languages[$id] . ': ', end($texts));
        $this->assertStringContainsString('{typo}', end($texts));
    }

    public function testLinks(): void
    {
        $this->save(['body' => '<p><a href="/x/">1</a> <a href="www.example.com">2</a> <a href="mailto:a@example.com">3</a> <a href="http://127.0.0.1:1/">4</a></p>']);
        $newsletter = $this->module->newsletters()->find($this->id);
        $links = $this->module->getNewsletterLinks($newsletter);
        $this->assertCount(3, $links);
        $this->assertStringEndsWith($this->wire->config->httpHost . '/x/', $links[0]);
        $count = count($this->texts(NewsletterCheck::WARNING));
        $states = [$links[0] => 'ok', $links[1] => 'invalid', $links[2] => '404'];
        $this->assertCount($count + 2, $this->texts(NewsletterCheck::WARNING, $states));
        $ok = count($this->texts(NewsletterCheck::OK));
        $this->assertCount($ok + 1, $this->texts(NewsletterCheck::OK, [$links[0] => 'ok']));
        $this->assertCount($count, $this->texts(NewsletterCheck::WARNING, [$links[0] => 'ok']));
    }
}
