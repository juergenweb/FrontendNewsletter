<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use FrontendNewsletter\Rules;
use FrontendNewsletter\SubscriberRepository as Repository;
use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendNewsletter;
use ProcessWire\HookEvent;
use ProcessWire\WireMail;

/** Email after the confirmation. The emails are replaced by a hook, nothing is sent. */
class WelcomeMailTest extends TestCase
{
    private const EMAIL = 'fnl-test@example.com';
    private const SETTINGS = ['welcomeMail', 'welcomeSubject', 'welcomeBody', 'nameFields', 'askGender', 'selfService', 'unsubscribedDays', 'operator'];

    private FrontendNewsletter $module;
    private Repository $repository;
    /** @var int[] */
    private array $lists = [];
    private array $config = [];
    private array $hooks = [];
    private string $confirmUrl = '';
    /** @var WireMail[] */
    private array $mails = [];
    private bool $fail = false;
    private mixed $wire;
    private ?int $newsletter = null;

    protected function setUp(): void
    {
        $this->wire = $GLOBALS['fnlTestWire'];
        $this->module = $this->wire->modules->get('FrontendNewsletter');
        $this->repository = $this->module->subscribers();
        $this->lists = [$this->repository->saveList(['title' => 'fnl-test A']), $this->repository->saveList(['title' => 'fnl-test B'])];
        foreach (self::SETTINGS as $name) {
            $this->config[$name] = $this->module->get($name);
        }
        $this->module->set('welcomeMail', 1);
        $this->module->set('welcomeSubject', '');
        $this->module->set('welcomeBody', '');
        $this->hooks[] = [$this->module, $this->module->addHookBefore('sendConfirmationMail', function (HookEvent $event): void {
            $this->confirmUrl = $event->arguments(1);
            $event->replace = true;
            $event->return = true;
        })];
        $this->hooks[] = [$this->wire, $this->wire->addHookBefore('WireMail::send', function (HookEvent $event): void {
            if ($this->fail) {
                throw new \RuntimeException('fnl-test');
            }
            $this->mails[] = $event->object;
            $event->replace = true;
            $event->return = 1;
        }, ['priority' => 900])];
    }

    protected function tearDown(): void
    {
        foreach ($this->hooks as [$object, $id]) {
            $object->removeHook($id);
        }
        foreach ($this->config as $name => $value) {
            $this->module->set($name, $value);
        }
        if ($this->newsletter) {
            $this->module->newsletters()->delete($this->newsletter);
        }
        array_map([$this->repository, 'deleteList'], $this->lists);
    }

    private function register(int $list, array $data = []): bool
    {
        $this->assertTrue($this->module->subscribe($data + ['email' => self::EMAIL], $this->lists[$list]));
        return $this->module->confirmSubscription(Rules::hashToken(substr(strrchr(strtok($this->confirmUrl, '#'), '='), 1)));
    }

    public function testSentOnceAfterTheConfirmation(): void
    {
        $this->assertTrue($this->module->subscribe(['email' => self::EMAIL], $this->lists[0]));
        $this->assertCount(0, $this->mails, 'not before the confirmation');
        $hash = Rules::hashToken(substr(strrchr(strtok($this->confirmUrl, '#'), '='), 1));
        $this->assertTrue($this->module->confirmSubscription($hash));
        $this->assertFalse($this->module->confirmSubscription($hash));
        $this->assertCount(1, $this->mails);
        $this->assertArrayHasKey(self::EMAIL, $this->mails[0]->to);

        $this->assertTrue($this->register(1));
        $this->assertCount(1, $this->mails, 'only another list');
    }

    public function testAgainAfterUnsubscribing(): void
    {
        $this->register(0);
        $this->module->unsubscribe((int)$this->repository->findByEmail($this->lists[0], self::EMAIL)['id']);
        $this->register(0);
        $this->assertCount(2, $this->mails);
    }

    public function testNotSentWhenSwitchedOffOrImported(): void
    {
        $this->module->importSubscribers([['email' => 'fnl-test-2@example.com']], $this->lists[0]);
        $this->module->set('welcomeMail', 0);
        $this->assertTrue($this->register(0));
        $this->assertCount(0, $this->mails);
    }

    public function testErrorDoesNotStopTheConfirmation(): void
    {
        $this->fail = true;
        $this->assertTrue($this->register(0));
        $this->assertSame(Repository::STATUS_ACTIVE, $this->repository->findByEmail($this->lists[0], self::EMAIL)['status']);
    }

    public function testTextNamesOnlyWhatIsPossible(): void
    {
        $this->module->set('unsubscribedDays', 21);
        $this->module->set('operator', "Jane <Doe>\nTown");
        $this->module->set('nameFields', 'optional');
        $this->module->set('askGender', '');
        $this->register(0, ['firstname' => 'Max <b>', 'lastname' => 'x']);
        $html = $this->mails[0]->bodyHTML;
        $this->assertStringContainsString('Max &lt;b&gt;', $html);
        $this->assertStringContainsString('Jane &lt;Doe&gt;<br>', str_replace('<br />', '<br>', $html));
        $this->assertStringContainsString('your name', $html);
        $this->assertStringNotContainsString('salutation', $html);
        $this->assertStringContainsString('21 days', $html);
        $this->assertStringContainsString('three links', $html);
        $this->assertDoesNotMatchRegularExpression('/\{[a-z]+\}/', $html . $this->mails[0]->body . $this->mails[0]->subject);
        foreach (['fnl_edit=', 'fnl_unsubscribe=', 'fnl_privacy=1'] as $param) {
            $this->assertSame(1, substr_count($html, $param), $param);
        }
        $this->assertArrayHasKey('List-Unsubscribe', $this->mails[0]->header);

        $this->module->set('selfService', 0);
        $html = $this->module->renderWelcomePreview();
        $this->assertStringNotContainsString('three links', $html);
        $this->assertStringNotContainsString('Change your data', $html);
    }

    public function testOwnTextAndLatestNewsletter(): void
    {
        $this->module->set('welcomeSubject', 'Hi {firstname}: {lists}');
        $this->module->set('welcomeBody', '<p>Own {email}</p><p class="x">{latestnewsletter}</p>');
        $this->register(0, ['firstname' => 'Max']);
        $this->assertStringContainsString('fnl-test A', $this->mails[0]->subject);
        $this->assertStringContainsString('Own ' . self::EMAIL, $this->mails[0]->bodyHTML);
        $this->assertStringNotContainsString('class="x"', $this->mails[0]->bodyHTML, 'no empty paragraph');

        $this->newsletter = $this->module->newsletters()->save(['list_ids' => [$this->lists[1]], 'subject' => 'Only B', 'body' => '<p>x</p>']);
        $this->wire->database->exec("UPDATE `frontendnewsletter_newsletters` SET `status` = 'sent', `finished_at` = '2099-01-01 00:00:00' WHERE `id` = " . $this->newsletter);
        $mail = fn(int $list): string => $this->module->createWelcomeMail(['email' => self::EMAIL], [$this->lists[$list]], 'https://example.com/')->bodyHTML;
        $this->assertStringNotContainsString('Only B', $mail(0), 'newsletters of other lists are not named');
        $this->assertStringContainsString('fnl_view=', $mail(1));
        $this->assertStringContainsString('>Only B</a>', $mail(1));
    }
}
