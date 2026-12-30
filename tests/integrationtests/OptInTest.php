<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use FrontendForms\Email;
use FrontendForms\Form;
use FrontendForms\Name;
use FrontendForms\Surname;
use FrontendNewsletter\SubscriberRepository as Repository;
use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendNewsletter;
use ProcessWire\HookEvent;

/** Checkbox for the newsletter in another form */
class OptInTest extends TestCase
{
    private const EMAIL = 'fnl-test@example.com';

    private FrontendNewsletter $module;
    private Repository $repository;
    private int $list;
    private int $mails = 0;
    private string $hookId;
    private array $config;

    protected function setUp(): void
    {
        $this->module = $GLOBALS['fnlTestWire']->modules->get('FrontendNewsletter');
        $this->repository = $this->module->subscribers();
        $this->list = $this->repository->saveList(['title' => 'fnl-test <Offers>']);
        $this->config = [$this->module->get('nameFields'), $this->module->get('askGender')];
        $this->hookId = (string)$this->module->addHookBefore('sendConfirmationMail', function (HookEvent $event): void {
            $this->mails++;
            $event->replace = true;
            $event->return = true;
        });
    }

    protected function tearDown(): void
    {
        $this->module->removeHook($this->hookId);
        $this->module->set('nameFields', $this->config[0]);
        $this->module->set('askGender', $this->config[1]);
        $this->repository->deleteList($this->list);
    }

    /** A form that was sent with these values */
    private function form(array $values): Form
    {
        $form = new class ('fnl-test-contact') extends Form {
            public array $sent = [];

            public function getValue(string $name): string|array|null
            {
                return $this->sent[str_replace('fnl-test-contact-', '', $name)] ?? null;
            }
        };
        $form->sent = $values;
        $form->add(new Name('name'));
        $form->add(new Surname('surname'));
        $form->add(new Email('email'));
        $form->add($this->module->getOptIn($this->list));
        return $form;
    }

    private function subscriber(): ?array
    {
        return $this->repository->findByEmail($this->list, self::EMAIL);
    }

    public function testCheckboxIsVoluntaryAndLinksToThePrivacyNotice(): void
    {
        $optIn = $this->module->getOptIn($this->list);
        $html = $optIn->render();
        $this->assertDoesNotMatchRegularExpression('/\s(checked|required)\b/', $html);
        $this->assertGreaterThan(strpos($html, '<input'), strpos($html, 'data-fnl-privacy') ?: strpos($html, '<a '), 'the text stands after the box');
        $label = (string)$optIn->getLabel()->getText();
        $this->assertStringContainsString('fnl-test &lt;Offers&gt;', $label, 'one of several lists: its name');
        $this->assertStringContainsString('target="_blank"', $label);
        $this->assertStringNotContainsString('Offers', (string)$this->module->getOptIn()->getLabel()->getText());
    }

    public function testNothingHappensWithoutTheTick(): void
    {
        $this->assertFalse($this->module->subscribeOptIn($this->form(['email' => self::EMAIL])));
        $this->assertFalse($this->module->subscribeOptIn(new Form('fnl-test-other')), 'a form without the checkbox');
        $this->assertNull($this->subscriber());
        $this->assertSame(0, $this->mails);
    }

    public function testTickStartsTheDoubleOptIn(): void
    {
        $this->module->set('nameFields', 'optional');
        $this->module->set('askGender', '');
        $form = $this->form(['email' => self::EMAIL, 'name' => 'Max', 'surname' => 'Doe', 'newsletter' => 'on']);
        $form->getAlert()->setText('Thanks');
        $this->assertTrue($this->module->subscribeOptIn($form, ['gender' => 'm']));
        $subscriber = $this->subscriber();
        $this->assertSame([Repository::STATUS_PENDING, 'Max', 'Doe', ''], [$subscriber['status'], $subscriber['firstname'], $subscriber['lastname'], $subscriber['gender']]);
        $this->assertSame(1, $this->mails);
        $this->assertStringStartsWith('Thanks<br><br>' . substr($this->module->getOptInMessage(), 0, 10), $form->getAlert()->getText());
    }

    public function testOnlyDataThatTheNewsletterAsksFor(): void
    {
        $this->module->set('nameFields', '');
        $this->module->subscribeOptIn($this->form(['email' => 'other@example.com', 'name' => 'Max', 'newsletter' => 'on']), ['email' => self::EMAIL, 'lastname' => 'Doe']);
        $this->assertSame(['', ''], [$this->subscriber()['firstname'], $this->subscriber()['lastname']]);
        $this->assertFalse($this->module->subscribeOptIn($this->form(['email' => 'no address', 'newsletter' => 'on'])));
    }
}
