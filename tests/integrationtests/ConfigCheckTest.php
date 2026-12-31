<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendNewsletter;
use ProcessWire\Inputfield;
use ProcessWire\WireInputData;

/** Wrong values in the module configuration. The form is only processed, nothing is saved. */
class ConfigCheckTest extends TestCase
{
    private const KEY = 'abcdefghijklmnop1234';

    private FrontendNewsletter $module;
    private mixed $wire;
    private array $config = [];
    private mixed $user;

    protected function setUp(): void
    {
        $this->wire = $GLOBALS['fnlTestWire'];
        $this->module = $this->wire->modules->get('FrontendNewsletter');
        $this->user = $this->wire->user;
        $this->wire->users->setCurrentUser($this->wire->users->get($this->wire->config->superUserPageID)); // may edit all languages
        foreach (['cronKey' => self::KEY, 'buttonColor' => '#112233', 'batchSize' => 20, 'batchPause' => 300, 'newsletterPage' => 1] as $name => $value) {
            $this->config[$name] = $this->module->get($name);
            $this->module->set($name, $value);
        }
    }

    protected function tearDown(): void
    {
        $this->wire->users->setCurrentUser($this->user);
        $this->module->setArray($this->config);
        $this->wire->notices->removeAll();
    }

    /** @return Inputfield the field after the values were sent */
    private function send(string $name, mixed $value, array $more = []): Inputfield
    {
        $this->wire->notices->removeAll();
        $form = $this->wire->modules->get('InputfieldForm');
        $this->module->getModuleConfigInputfields($form);
        foreach ([$name => $value] + $more as $key => $text) {
            $field = $form->getChildByName(explode('__', $key)[0]);
            $data = new WireInputData();
            $data->set($key, $text);
            if ($key !== $field->attr('name')) {
                $data->set($field->attr('name'), '');
            }
            $field->getErrors(true); // ProcessWire keeps errors in the session
            $field->processInput($data);
        }
        return $form->getChildByName(explode('__', $name)[0]);
    }

    private function warnings(): string
    {
        return implode("\n", array_map(fn($notice): string => (string)$notice->text, iterator_to_array($this->wire->notices, false)));
    }

    public function testWrongValuesAreNotSaved(): void
    {
        $admin = $this->wire->config->adminRootPageID;
        foreach (['cronKey' => ['abc', self::KEY . '&x', self::KEY . "\u{e4}"], 'buttonColor' => ['red', '#12', '#12345g'], 'batchSize' => ['', 'x'], 'batchPause' => ['', 'x'],
            'newsletterPage' => [$admin, 99999999]] as $name => $values) {
            foreach ($values as $value) {
                $field = $this->send($name, $value);
                $this->assertEquals($this->module->get($name), $field->attr('value'), "$name $value");
                $this->assertCount(1, $field->getErrors(), "$name $value");
            }
        }
    }

    public function testCorrectValues(): void
    {
        foreach ([['cronKey', str_repeat('x', 16), str_repeat('x', 16)], ['cronKey', '', ''], ['buttonColor', '2A6ebb', '#2A6ebb'], ['buttonColor', '#abc', '#abc'], ['buttonColor', '', ''],
            ['batchSize', '5', 5], ['batchPause', '0', 0], ['newsletterPage', 1, 1], ['newsletterPage', 0, 0]] as [$name, $value, $expected]) {
            $field = $this->send($name, $value);
            $this->assertEquals($expected, $field->attr('value'), "$name $value");
            $this->assertSame([], $field->getErrors(), "$name $value");
        }
    }

    public function testAWrongOldKeyIsReplaced(): void
    {
        $this->module->set('cronKey', 'abc');
        $field = $this->send('cronKey', 'abc');
        $this->assertSame('', $field->attr('value'), 'empty: a new key is created');
        $this->assertCount(1, $field->getErrors());
    }

    public function testEmptyNumbersUseTheDefault(): void
    {
        $this->module->set('batchSize', '');
        $this->assertSame(10, $this->module->getBatchSize());
        $this->module->set('batchSize', -3);
        $this->assertSame(1, $this->module->getBatchSize());
    }

    public function testLinksLeadToAPageThatVisitorsCanOpen(): void
    {
        $this->module->set('newsletterPage', $this->wire->config->adminRootPageID);
        $url = (new \ReflectionMethod($this->module, 'linkUrl'))->invoke($this->module, 'fnl_test', 'x');
        $this->assertSame($this->wire->pages->get(1)->httpUrl . '?fnl_test=x', $url);
    }

    public function testUnknownPlaceholders(): void
    {
        foreach (['confirmBody' => '{confirmlink} {fristname}', 'confirmSubject' => '{fristname}', 'welcomeSubject' => '{fristname}', 'welcomeBody' => '<p>{operator} {fristname}</p>',
            'privacyTemplate' => '<p>{operator} {fristname}</p>'] as $name => $text) {
            $field = $this->send($name, $text);
            $this->assertStringContainsString('{fristname}', $this->warnings(), $name);
            $this->assertStringNotContainsString('{operator}', $this->warnings(), $name);
            $this->assertStringContainsString('{fristname}', $field->attr('value'), 'the text is saved');
        }
        foreach (['confirmBody' => '{confirmlink} {lists} {gender} {firstname} {lastname} {email}', 'privacyTemplate' => $this->module->getSamplePrivacyTemplate()] as $name => $text) {
            $this->send($name, $text);
            $this->assertStringNotContainsString('placeholder', $this->warnings(), $name);
        }
    }

    public function testUnknownPlaceholderInAnotherLanguage(): void
    {
        foreach ($this->wire->languages ?: [] as $language) {
            if (!$language->isDefault()) {
                $this->send('confirmSubject__' . $language->id, '{fristname}');
                $this->assertStringContainsString('{fristname}', $this->warnings());
                return;
            }
        }
        $this->markTestSkipped('Needs a website with two languages.');
    }

    public function testPrivacyPageAndOperator(): void
    {
        $this->send('privacyNoticePage', 0);
        $this->assertStringContainsString('does not name the operator', $this->warnings());
        $this->send('operator', 'Jane Doe', ['privacyNoticePage' => 0]);
        $this->assertSame('', $this->warnings());
        $this->send('privacyNoticePage', 1);
        $this->assertSame('', $this->warnings(), 'a public page replaces the notice');
        $this->send('operator', 'Jane Doe', ['privacyNoticePage' => $this->wire->config->adminRootPageID]);
        $this->assertStringContainsString('Until it is public', $this->warnings());
    }

    public function testMinimumTimeKeepsZeroAndEmptyApart(): void
    {
        $this->assertSame('', $this->send('minTime', '')->attr('value'));
        $this->assertSame(0, $this->send('minTime', '0')->attr('value'));
        $this->assertSame(8, $this->send('minTime', '8')->attr('value'));
    }
}
