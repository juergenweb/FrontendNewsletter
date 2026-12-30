<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use PHPUnit\Framework\TestCase;
use ProcessWire\Field;
use ProcessWire\Fieldgroup;
use ProcessWire\FrontendNewsletter;
use ProcessWire\Page;
use ProcessWire\Template;

/**
 * Texts of a page for a newsletter. Fields, template and page are created for the test and deleted afterwards.
 */
class PageTextsTest extends TestCase
{
    private static array $fields = [];
    private static Template $template;
    private static Page $page;
    private FrontendNewsletter $module;

    public static function setUpBeforeClass(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        $fieldgroup = $wire->wire(new Fieldgroup());
        $fieldgroup->name = 'fnl_test_texts';
        $fieldgroup->add($wire->fields->get('title'));
        foreach (['fnl_test_html' => 'FieldtypeTextarea', 'fnl_test_plain' => 'FieldtypeTextarea', 'fnl_test_line' => 'FieldtypeText',
            'fnl_test_empty' => 'FieldtypeTextarea', 'fnl_test_secret' => 'FieldtypeText', 'fnl_test_link' => 'FieldtypeURL'] as $name => $type) {
            $field = $wire->wire(new Field());
            $field->name = $name;
            $field->type = $wire->modules->get($type);
            $field->label = $name === 'fnl_test_html' ? 'Text & more' : '';
            if ($name === 'fnl_test_html') {
                $field->set('contentType', 1);
            }
            if ($name === 'fnl_test_secret') {
                $field->set('useRoles', true);
            }
            $field->save();
            $fieldgroup->add($field);
            self::$fields[] = $field;
        }
        $fieldgroup->save();
        self::$template = $wire->wire(new Template());
        self::$template->name = 'fnl_test_texts';
        self::$template->fieldgroup = $fieldgroup;
        self::$template->filename = $wire->config->paths->templates . 'home.php';
        self::$template->save();
        self::$page = $wire->pages->add('fnl_test_texts', 1, 'fnl-test-texts', [
            'title' => 'Title & text',
            'fnl_test_html' => '<h2>Head</h2><p onclick="x()">Hi <a href="#more">more</a><script>alert(1)</script></p><p><img src="/i.jpg" alt=""></p>'
                . '<iframe src="https://www.youtube.com/embed/1"></iframe><form><input name="a"><button>Send</button></form><p>{firstname}</p>',
            'fnl_test_plain' => "First <b>\nline\n\nSecond",
            'fnl_test_line' => 'Intro',
            'fnl_test_empty' => ' ',
            'fnl_test_secret' => 'Secret',
            'fnl_test_link' => 'https://example.com/',
        ]);
    }

    public static function tearDownAfterClass(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        $wire->pages->delete(self::$page);
        $fieldgroup = self::$template->fieldgroup;
        $wire->templates->delete(self::$template);
        $wire->fieldgroups->delete($fieldgroup);
        foreach (self::$fields as $field) {
            $wire->fields->delete($field);
        }
    }

    protected function setUp(): void
    {
        $this->module = $GLOBALS['fnlTestWire']->modules->get('FrontendNewsletter');
    }

    private function texts(): array
    {
        return array_column($this->module->getPageTexts($GLOBALS['fnlTestWire']->pages->getFresh(self::$page->id))['texts'], null, 'name');
    }

    public function testFilledTextFieldsWithoutProtectedOnes(): void
    {
        $result = $this->module->getPageTexts(self::$page);
        $this->assertSame('Title & text', $result['title']);
        $this->assertSame(['fnl_test_html', 'fnl_test_plain', 'fnl_test_line'], array_keys($this->texts()), 'no empty, protected and URL field');
        $this->assertSame('Text & more', $this->texts()['fnl_test_html']['label']);
        $this->assertSame('fnl_test_plain', $this->texts()['fnl_test_plain']['label'], 'no label: the name');
    }

    public function testHtmlIsReadyForTheEmail(): void
    {
        $html = $this->texts()['fnl_test_html']['html'];
        foreach (['<script', 'alert', 'onclick', '<iframe', '<form', 'Send'] as $blocked) {
            $this->assertStringNotContainsString($blocked, $html);
        }
        $this->assertStringContainsString('href="' . self::$page->httpUrl . '#more"', $html);
        $this->assertMatchesRegularExpression('#src="https?://[^/"]+/i\.jpg"#', $html);
        $this->assertStringContainsString('{firstname}', $html);
    }

    public function testPlainTextIsEscaped(): void
    {
        $this->assertStringContainsString('First &lt;b&gt;', $this->texts()['fnl_test_plain']['html']);
        $this->assertSame(2, substr_count($this->texts()['fnl_test_plain']['html'], '<p>'));
    }

    public function testNoTextsOfAPageThatTheUserMayNotSee(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        $hidden = $wire->pages->get($wire->config->adminRootPageID);
        $this->assertSame(['title' => '', 'texts' => []], $this->module->getPageTexts($hidden));
    }
}
