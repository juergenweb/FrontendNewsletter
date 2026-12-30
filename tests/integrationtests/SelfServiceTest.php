<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use FrontendNewsletter\Statistics;
use FrontendNewsletter\SubscriberRepository as Repository;
use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendNewsletter;

/** Subscribers change their data with a personal link */
class SelfServiceTest extends TestCase
{
    private const EMAIL = 'fnl-test@example.com';

    private FrontendNewsletter $module;
    private Repository $repository;
    private int $news;
    private int $offers;
    private int $internal;
    private array $config = [];

    protected function setUp(): void
    {
        $this->module = $GLOBALS['fnlTestWire']->modules->get('FrontendNewsletter');
        $this->repository = $this->module->subscribers();
        $this->news = $this->repository->saveList(['title' => 'fnl-test News']);
        $this->offers = $this->repository->saveList(['title' => 'fnl-test <Offers>']);
        $this->internal = $this->repository->saveList(['title' => 'fnl-test Internal', 'public' => false]);
        foreach (['selfService' => 1, 'askGender' => 'optional', 'nameFields' => 'optional', 'userGenderField' => '', 'salutations' => ''] as $name => $value) {
            $this->config[$name] = $this->module->get($name);
            $this->module->set($name, $value);
        }
        $this->module->addSubscriber(['email' => self::EMAIL, 'firstname' => 'Jane', 'lastname' => 'Doe', 'gender' => 'f'], [$this->news], true);
    }

    protected function tearDown(): void
    {
        $_GET = [];
        foreach ($this->config as $name => $value) {
            $this->module->set($name, $value);
        }
        foreach ([$this->news, $this->offers, $this->internal] as $id) {
            $this->repository->deleteList($id);
        }
        $GLOBALS['fnlTestWire']->database->exec('DELETE FROM `' . Repository::TABLE_SUBSCRIBERS . "` WHERE `email` LIKE 'fnl-test%@example.com'");
    }

    private function row(int $list): ?array
    {
        return $this->repository->findByEmail($list, self::EMAIL);
    }

    private function update(array $data, ?array $lists = null): bool
    {
        return $this->module->updateSubscriber((int)$this->row($this->news)['subscriber_id'], $data, $lists);
    }

    private function page(string $url): string
    {
        parse_str((string)parse_url($url, PHP_URL_QUERY), $_GET);
        (new \ReflectionProperty($this->module, 'linkRendered'))->setValue($this->module, false);
        return (new \ReflectionMethod($this->module, 'renderLink'))->invoke($this->module);
    }

    public function testLinkOpensOnlyTheOwnData(): void
    {
        $id = (int)$this->row($this->news)['id'];
        $url = $this->module->getEditUrl($id, 7);
        $this->assertStringContainsString('&fnl_newsletter=7', $url);
        $html = $this->page($url);
        foreach ([self::EMAIL, 'value="Jane"', 'value="Doe"', 'fnl-test &lt;Offers&gt;', 'fnl_unsubscribe='] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('fnl-test Internal', $html, 'lists that are not offered stay hidden');

        // neither a guessed token nor the one of the unsubscribe link
        $wrong = [preg_replace('/fnl_edit=\d+/', 'fnl_edit=' . ($id + 1), $url), str_replace('fnl_unsubscribe', 'fnl_edit', $this->module->getUnsubscribeUrl($id))];
        foreach ($wrong as $link) {
            $this->assertStringNotContainsString('Jane', $this->page($link));
        }
    }

    public function testLinksOfTestEmailsSayThatTheyAreSamples(): void
    {
        $html = $this->module->renderNewsletterPreview(['subject' => 'Test', 'body' => '<p>Text</p>', 'page_id' => 0, 'link_text' => '']);
        $this->assertSame(2, preg_match_all('#href="([^"]*fnl_(?:edit|unsubscribe)=[^"]*)"#', $html, $links));
        foreach ($links[1] as $link) {
            $page = $this->page(html_entity_decode($link));
            $this->assertStringContainsString('sample link', $page);
            $this->assertStringContainsString('id="' . parse_url($link, PHP_URL_FRAGMENT) . '"', $page, 'the link jumps to the box');
            $this->assertStringNotContainsString('<form', $page);
            $this->assertStringNotContainsString('sample link', $this->page(preg_replace('/=0#/', '=1-abc#', html_entity_decode($link))), 'a wrong link is no sample');
        }
    }

    public function testNoteNamesOnlyTheFieldsOfTheForm(): void
    {
        $url = $this->module->getEditUrl((int)$this->row($this->news)['id']);
        $note = function () use ($url): string {
            preg_match('#</h2>(.*?)<form#s', $this->page($url), $match);
            return $match[1] ?? '';
        };
        $all = $note();
        $this->assertSame(3, substr_count($all, '<p>'), $all);
        $this->module->set('askGender', '');
        $this->module->set('nameFields', '');
        $this->repository->update((int)$this->row($this->news)['subscriber_id'], ['firstname' => '', 'lastname' => '', 'gender' => '']);
        $this->assertSame(substr_count($all, ', ') - 3, substr_count($note(), ', '), 'without salutation, first and last name');
    }

    public function testNoAccessWithoutActiveSubscriptionOrIfSwitchedOff(): void
    {
        $id = (int)$this->row($this->news)['id'];
        $url = $this->module->getEditUrl($id);
        $this->module->set('selfService', 0);
        $this->assertSame('', $this->module->getEditUrl($id));
        $this->assertStringNotContainsString(self::EMAIL, $this->page($url));
        $this->assertStringContainsString('no longer offered', $this->page($url));
        $this->module->set('selfService', 1);
        $this->module->unsubscribe($id);
        $this->assertStringNotContainsString(self::EMAIL, $this->page($url));
        $this->assertStringContainsString('not subscribed', $this->page($url));
        $this->assertStringContainsString('does not belong to any', $this->page(preg_replace('/=\d+-/', '=999999-', $url)));
        $this->assertFalse($this->update(['firstname' => 'X'], [$this->news]), 'an old link does not subscribe again');
        $this->assertSame('unsubscribed', $this->row($this->news)['status']);
    }

    public function testChangeData(): void
    {
        $this->assertTrue($this->update(['firstname' => ' Max ', 'gender' => 'm', 'language_id' => 999999]));
        $row = $this->row($this->news);
        $this->assertSame(['Max', 'Doe', 'm'], [$row['firstname'], $row['lastname'], $row['gender']], 'fields that are not in the form stay');
        $this->assertNotSame(999999, (int)$row['language_id']);
        $languages = array_keys($this->module->getLanguageTitles());
        if ($languages) {
            $this->update(['language_id' => (string)end($languages)]);
            $this->assertSame(end($languages), (int)$this->row($this->news)['language_id']);
        }
        $this->update(['gender' => 'none', 'firstname' => '']);
        $this->assertSame(['', ''], [$this->row($this->news)['gender'], $this->row($this->news)['firstname']]);
    }

    public function testASalutationThatIsNotOfferedAnyMoreStays(): void
    {
        $this->repository->update((int)$this->row($this->news)['subscriber_id'], ['gender' => 't:Dr.']);
        $this->assertStringContainsString('Dr.', $this->page($this->module->getEditUrl((int)$this->row($this->news)['id'])));
        $this->update(['gender' => 't:Dr.']);
        $this->assertSame('t:Dr.', $this->row($this->news)['gender']);
    }

    public function testChangeLists(): void
    {
        $this->assertFalse($this->update([], []), 'at least one list');
        $this->assertFalse($this->update([], [999999]));
        $this->assertTrue($this->update([], [$this->offers]));
        $this->assertSame(['unsubscribed', 'active', 'Jane'], [$this->row($this->news)['status'], $this->row($this->offers)['status'], $this->row($this->offers)['firstname']]);
        $this->assertNotNull($this->row($this->offers)['confirmed_at']);
        $this->assertTrue($this->update([], [$this->news, $this->offers]));
        $row = $this->row($this->news);
        $this->assertSame(['active', null], [$row['status'], $row['unsubscribed_at']]);

        $numbers = [];
        foreach ($GLOBALS['fnlTestWire']->database->query('SELECT * FROM `' . Statistics::TABLE . '` WHERE `list_id` = ' . $this->news)->fetchAll(\PDO::FETCH_ASSOC) as $line) {
            $numbers[$line['metric']] = (int)$line['number'];
        }
        ksort($numbers);
        $this->assertSame(['added' => 1, 'completed' => 1, 'confirmed' => 1, 'registered' => 1, 'unsubscribed' => 1], $numbers);
    }

    public function testAnOpenRegistrationIsConfirmed(): void
    {
        $this->repository->register($this->offers, ['email' => self::EMAIL], str_repeat('a', 64));
        $this->assertTrue($this->update([], [$this->news]));
        $this->assertSame('pending', $this->row($this->offers)['status'], 'not chosen: stays open');
        $this->assertTrue($this->update([], [$this->news, $this->offers]));
        $this->assertSame(['active', null], [$this->row($this->offers)['status'], $this->row($this->offers)['confirm_hash']]);
    }

    public function testLinkInTheNewsletter(): void
    {
        $html = fn(string $body, string $unsubscribe, string $edit): string => (string)$this->module->createNewsletterMail(
            ['subject' => 'x', 'body' => $body, 'page_id' => 0, 'link_text' => ''], ['email' => self::EMAIL], $unsubscribe, $edit)->bodyHTML;
        $edit = 'https://example.com/?fnl_edit=1';
        foreach (['<p>Hi</p>', '<p>{unsubscribelink}</p>', '<p>{editlink}</p>', '<p>{editlink} {unsubscribelink}</p>'] as $body) {
            $this->assertSame(1, substr_count($html($body, 'https://example.com/?u=1', $edit), 'href="' . $edit . '"'), $body);
        }
        $this->assertStringNotContainsString('{editlink}', $html('<p>{editlink}</p>', 'https://example.com/?u=1', ''));
        $this->assertStringNotContainsString('fnl_edit', $this->module->renderBrowserView(['subject' => 'x', 'body' => '<p>{editlink}</p>', 'page_id' => 0, 'link_text' => '']));
    }
}
