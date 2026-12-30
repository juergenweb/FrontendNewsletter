<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use FrontendNewsletter\SubscriberRepository as Repository;
use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendNewsletter;

class NewsletterTest extends TestCase
{
    private const NEWSLETTER = ['subject' => 'News for {firstname}', 'body' => '<p>Hello {firstname},</p>', 'page_id' => 0, 'link_text' => ''];
    private const RECIPIENT = ['email' => 'fnl-test@example.com', 'firstname' => 'Max', 'lastname' => '<b>Test</b>', 'language_id' => 0];
    private const URL = 'https://example.com/?fnl_unsubscribe=1-abc';

    private FrontendNewsletter $module;
    private int $list;

    protected function setUp(): void
    {
        $this->module = $GLOBALS['fnlTestWire']->modules->get('FrontendNewsletter');
        $this->list = $this->module->subscribers()->addList('fnl-test');
    }

    protected function tearDown(): void
    {
        $database = $GLOBALS['fnlTestWire']->database;
        $database->exec('DELETE FROM `' . Repository::TABLE_SUBSCRIPTIONS . '` WHERE `list_id` = ' . $this->list);
        $database->exec('DELETE FROM `' . Repository::TABLE_LISTS . '` WHERE `id` = ' . $this->list);
        $database->exec('DELETE FROM `' . Repository::TABLE_SUBSCRIBERS . "` WHERE `email` LIKE 'fnl-test%@example.com'");
    }

    private function html(array $change = []): string
    {
        return (string)$this->module->createNewsletterMail($change + self::NEWSLETTER, self::RECIPIENT, self::URL)->bodyHTML;
    }

    public function testEveryNewsletterHasOneUnsubscribeLink(): void
    {
        $this->assertSame(1, substr_count($this->html(), 'href="' . self::URL . '"'));
        $this->assertSame(1, substr_count($this->html(['body' => '<p>{unsubscribelink}</p><p>End</p>']), 'href="' . self::URL . '"'));
    }

    public function testNamesAreInsertedAndEscaped(): void
    {
        $mail = $this->module->createNewsletterMail(['body' => '<p>{firstname} {lastname}</p>'] + self::NEWSLETTER, self::RECIPIENT, self::URL);
        $this->assertSame('News for Max', $mail->subject);
        $this->assertStringContainsString('Max &lt;b&gt;Test&lt;/b&gt;', $mail->bodyHTML);
    }

    public function testTheLinkedPageGetsAButtonWithTheOwnText(): void
    {
        $home = $GLOBALS['fnlTestWire']->pages->get(1);
        $html = $this->html(['page_id' => 1, 'link_text' => 'Go & read']);
        $this->assertStringContainsString('href="' . $home->httpUrl . '"', $html);
        $this->assertStringContainsString('Go &amp; read', $html);
        $this->assertStringNotContainsString('{pagelink}', $this->html());
    }

    public function testTheButtonLooksLikeTheOneOfTheEmailTemplate(): void
    {
        $before = [$this->module->get('emailTemplate'), $this->module->get('buttonColor')];
        try {
            $this->module->set('emailTemplate', 'template_2.html');
            $this->module->set('buttonColor', '');
            $this->assertStringContainsString('fillcolor="#1f6f8b"', $this->html(['page_id' => 1]));
            $this->module->set('buttonColor', '#ffcc00');
            $this->assertStringContainsString('fillcolor="#ffcc00"', $this->html(['page_id' => 1]));
            $mail = $this->module->createNewsletterMail(['page_id' => 1, 'link_text' => 'Only once'] + self::NEWSLETTER, self::RECIPIENT, self::URL);
            $this->assertSame(1, substr_count($mail->body, 'Only once'), 'plain text without the part for Outlook');
        } finally {
            $this->module->set('emailTemplate', $before[0]);
            $this->module->set('buttonColor', $before[1]);
        }
    }

    public function testAPageThatVisitorsCannotOpenIsNotLinked(): void
    {
        $admin = $GLOBALS['fnlTestWire']->config->adminRootPageID;
        $this->assertSame($this->html(), $this->html(['page_id' => $admin, 'link_text' => 'Admin']));
    }

    /** The other language of the test website */
    private function otherLanguage(): int
    {
        foreach ($GLOBALS['fnlTestWire']->languages ?: [] as $language) {
            if (!$language->isDefault()) {
                return (int)$language->id;
            }
        }
        $this->markTestSkipped('Needs a website with two languages.');
    }

    public function testEverybodyGetsTheOwnLanguage(): void
    {
        $id = $this->otherLanguage();
        $newsletter = ['page_id' => 1, 'link_text' => 'Read', 'translations' => [$id => ['subject' => 'Neues', 'body' => '<p>Guten Tag</p>', 'link_text' => 'Lesen']]] + self::NEWSLETTER;
        $mail = fn(array $newsletter, int $language) => $this->module->createNewsletterMail($newsletter, ['language_id' => $language] + self::RECIPIENT, self::URL);
        $this->assertSame(['News for Max', 'Neues'], [$mail($newsletter, 0)->subject, $mail($newsletter, $id)->subject]);
        $this->assertStringContainsString('Guten Tag', $mail($newsletter, $id)->bodyHTML);
        $this->assertStringContainsString('>Lesen<', $mail($newsletter, $id)->bodyHTML);
        $this->assertStringNotContainsString('Guten Tag', $mail($newsletter, 0)->bodyHTML);
        // no text in this language: everything in the default language
        $newsletter['translations'][$id]['body'] = '<p>&nbsp;</p>';
        $this->assertSame('News for Max', $mail($newsletter, $id)->subject);
        $this->assertStringContainsString('>Read<', $mail($newsletter, $id)->bodyHTML);
        // no subject
        $newsletter['translations'][$id] = ['subject' => ' ', 'body' => '<p>Guten Tag</p>'];
        $this->assertSame('News for Max', $mail($newsletter, $id)->subject);
    }

    public function testTranslationsAreStored(): void
    {
        $repository = $this->module->newsletters();
        $id = $repository->save(['list_ids' => [$this->list], 'translations' => [5 => ['subject' => ' Ä ', 'body' => '<p>ß</p>', 'link_text' => ''], 6 => ['subject' => '', 'body' => '<p>&nbsp;</p>']]] + self::NEWSLETTER);
        $this->assertSame([5 => ['subject' => 'Ä', 'body' => '<p>ß</p>', 'link_text' => '']], $repository->find($id)['translations']);
        $repository->save(self::NEWSLETTER, $id);
        $this->assertSame([], $repository->find($id)['translations']);
        $repository->delete($id);
    }

    public function testThePreviewLooksLikeTheEmail(): void
    {
        $html = $this->module->renderNewsletterPreview(self::NEWSLETTER);
        $this->assertStringContainsString('Hello', $html);
        $this->assertStringContainsString('fnl_unsubscribe=0', $html, 'no real unsubscribe link');
    }

    public function testNewsletterIsSavedAndChanged(): void
    {
        $repository = $this->module->newsletters();
        $id = $repository->save(['list_ids' => [$this->list]] + self::NEWSLETTER);
        try {
            $this->assertSame($id, $repository->save(['subject' => 'Changed'] + self::NEWSLETTER, $id));
            $this->assertSame(['Changed', $this->list, 'draft'], [$repository->find($id)['subject'], (int)$repository->find($id)['list_id'], $repository->find($id)['status']]);
        } finally {
            $this->assertTrue($repository->delete($id));
        }
        $this->assertNull($repository->find($id));
    }

    public function testImportSkipsExistingAndUnsubscribedAddresses(): void
    {
        $rows = [['email' => 'fnl-test-a@example.com', 'firstname' => 'A'], ['email' => 'fnl-test-b@example.com'], ['email' => 'no address']];
        $this->assertSame(['imported' => 2, 'skipped' => 0, 'invalid' => 1], $this->module->importSubscribers($rows, $this->list));
        $repository = $this->module->subscribers();
        $repository->unsubscribe((int)$repository->findByEmail($this->list, 'fnl-test-a@example.com')['id']);
        $this->assertSame(['imported' => 0, 'skipped' => 2, 'invalid' => 1], $this->module->importSubscribers($rows, $this->list));
        $this->assertSame(['pending' => 0, 'active' => 1, 'unsubscribed' => 1], $repository->countByStatus($this->list));
    }

    public function testSearchAndDelete(): void
    {
        $repository = $this->module->subscribers();
        $this->module->importSubscribers([['email' => 'fnl-test-a@example.com', 'firstname' => 'Anna', 'lastname' => 'Bauer'], ['email' => 'fnl-test-b@example.com', 'firstname' => '100%']], $this->list);
        $this->assertSame(2, $repository->search($this->list)['total']);
        $this->assertSame(1, $repository->search($this->list, 'anna b')['total']);
        $this->assertSame(1, $repository->search($this->list, '%')['total'], 'no wildcard');
        $this->assertSame(0, $repository->search($this->list, '', Repository::STATUS_PENDING)['total']);
        $this->assertCount(1, $repository->search($this->list, '', '', 1, 1)['rows']);
        $this->assertTrue($repository->delete((int)$repository->findByEmail($this->list, 'fnl-test-a@example.com')['id']));
        $left = $GLOBALS['fnlTestWire']->database->query('SELECT `email` FROM `' . Repository::TABLE_SUBSCRIBERS . "` WHERE `email` LIKE 'fnl-test%'")->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertSame(['fnl-test-b@example.com'], $left);
    }
}
