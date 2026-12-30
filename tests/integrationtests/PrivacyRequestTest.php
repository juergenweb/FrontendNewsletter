<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use FrontendNewsletter\SubscriberRepository as Repository;
use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendNewsletter;
use ProcessWire\HookEvent;
use ProcessWire\ProcessFrontendNewsletter;

/** Data protection requests: access (PDF, JSON, email) and deletion */
class PrivacyRequestTest extends TestCase
{
    private const EMAIL = 'fnl-test.person@gmail.com';

    private FrontendNewsletter $module;
    private Repository $repository;
    /** @var int[] */
    private array $lists = [];
    private mixed $wire;

    protected function setUp(): void
    {
        $this->wire = $GLOBALS['fnlTestWire'];
        $this->module = $this->wire->modules->get('FrontendNewsletter');
        $this->repository = $this->module->subscribers();
        $this->lists = [$this->repository->saveList(['title' => 'fnl-test <Offers>']), $this->repository->saveList(['title' => 'fnl-test Events'])];
        $this->module->importSubscribers([['email' => self::EMAIL, 'firstname' => 'Zoë', 'lastname' => 'Ångström', 'gender' => '']], $this->lists[0]);
        $this->repository->register($this->lists[1], ['email' => 'fnltestperson+news@googlemail.com'], hash('sha256', 'fnl-test-token'));
        $this->repository->import($this->lists[1], ['email' => 'fnl-other@gmail.com', 'lastname' => 'Other']);
    }

    protected function tearDown(): void
    {
        foreach ($this->lists as $list) {
            foreach ($this->repository->search($list)['rows'] as $row) {
                $this->repository->delete((int)$row['id']);
            }
            $this->repository->deleteList($list);
        }
    }

    public function testDataOfAllListsAndVariantsOfTheAddress(): void
    {
        $entries = $this->module->getPrivacyRequestData(' FNL-Test.Person@Gmail.com ');
        $this->assertCount(1, $entries, 'fnl-testperson is another mailbox than fnltestperson');
        $this->assertStringContainsString('fnl-test <Offers>', $entries[0]['title']);
        $this->assertContains('Ångström', array_column($entries[0]['rows'], 1));
        $this->assertCount(1, $this->module->getPrivacyRequestData('f.nl-testperson+x@googlemail.com'));
        $this->assertCount(1, $this->module->getPrivacyRequestData('fnltest.person@gmail.com'));
        $this->assertSame([], $this->module->getPrivacyRequestData('no address'));
        $this->assertSame([], $this->module->getPrivacyRequestData('fnl-%@gmail.com'));
    }

    public function testReportAndJsonWithoutInternalValues(): void
    {
        $pdf = $this->module->buildPrivacyReport(self::EMAIL, null, false, false);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString(self::EMAIL, $pdf);
        $this->assertStringContainsString('fnl-test <Offers>', $pdf);
        $this->assertStringNotContainsString('Other', $pdf);
        $this->assertStringStartsWith('%PDF-', $this->module->buildPrivacyReport('fnl-nobody@example.com'), 'also an answer without data');

        $json = $this->module->buildPrivacyJson('fnltestperson@gmail.com');
        $data = json_decode($json, true);
        $this->assertSame('pending', $data['newsletters'][0]['status']);
        $this->assertArrayNotHasKey('firstname', $data['newsletters'][0]);
        $this->assertStringNotContainsString(hash('sha256', 'fnl-test-token'), $json);
    }

    public function testEmailWithBothFiles(): void
    {
        $mails = [];
        $hook = $this->wire->addHookBefore('WireMail::send', function (HookEvent $event) use (&$mails): void {
            $files = [];
            foreach ($event->object->attachments as $name => $file) {
                $files[$name] = [$file, file_get_contents($file)];
            }
            $mails[] = [$event->object->to, $event->object->subject, $event->object->body, $files];
            $event->replace = true;
            $event->return = 1;
        });
        $this->assertTrue($this->module->sendPrivacyReport(self::EMAIL));
        $this->assertTrue($this->module->sendPrivacyReport(self::EMAIL, 'My subject', 'My {email} text'));
        $this->wire->removeHook($hook);

        $this->assertSame([self::EMAIL], array_values($mails[0][0]));
        [$subject, $body] = $this->module->getPrivacyMailTextsFor(self::EMAIL);
        $this->assertSame([$subject, $body], [$mails[0][1], $mails[0][2]]);
        $this->assertCount(2, $mails[0][3]);
        foreach ($mails[0][3] as $name => [$file, $content]) {
            $this->assertStringStartsWith(str_ends_with($name, '.pdf') ? '%PDF-' : '{', $content);
            $this->assertFileDoesNotExist($file, 'the personal data does not stay in the folder for temporary files');
        }
        $this->assertSame(['My subject', 'My {email} text'], [$mails[1][1], $mails[1][2]]);
    }

    public function testDeletionOnlyOfTheChosenLists(): void
    {
        $this->repository->activateList((int)$this->repository->findByEmail($this->lists[0], self::EMAIL)['subscriber_id'], $this->lists[1]);
        $entries = $this->module->getPrivacyRequestData(self::EMAIL);
        $this->assertCount(2, $entries);
        $other = (int)$this->repository->findByEmail($this->lists[1], 'fnl-other@gmail.com')['id'];
        $this->assertSame(1, $this->module->erasePrivacyData(self::EMAIL, [(int)$entries[0]['row']['id'], $other]));
        $this->assertCount(1, $this->module->getPrivacyRequestData(self::EMAIL));
        $this->assertNotNull($this->repository->find($other), 'never the data of somebody else');
        $this->assertSame(1, $this->module->erasePrivacyData(self::EMAIL));
        $this->assertSame([], $this->module->getPrivacyRequestData(self::EMAIL));
    }

    public function testPermissionAndLog(): void
    {
        $this->assertGreaterThan(0, $this->wire->permissions->get(FrontendNewsletter::PRIVACY_PERMISSION)->id);
        $this->assertFalse($this->module->canHandlePrivacyRequests($this->wire->users->getGuestUser()));
        $this->module->logPrivacyRequest(self::EMAIL, 'test');
        $line = $this->wire->log->getEntries(FrontendNewsletter::LOG, ['limit' => 1]);
        $text = (string)(reset($line)['text'] ?? '');
        $this->assertStringContainsString($this->module->privacyHash(self::EMAIL), $text);
        $this->assertStringNotContainsString(self::EMAIL, $text);
    }

    public function testPage(): void
    {
        require_once dirname(__DIR__, 2) . '/ProcessFrontendNewsletter.module';
        $process = $this->wire->wire(new ProcessFrontendNewsletter());
        $html = $process->renderPrivacyPage(self::EMAIL, true);
        $this->assertStringContainsString('fnl-test &lt;Offers&gt;', $html);
        $this->assertStringContainsString('name="fnl_mail_body"', $html);
        $this->assertStringContainsString('name="fnl_confirm_erase"', $html);
        $this->assertStringNotContainsString('name="fnl_erase', $process->renderPrivacyPage('fnl-nobody@example.com'));
    }
}
