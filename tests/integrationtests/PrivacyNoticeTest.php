<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use FrontendNewsletter\PrivacyNotice;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendNewsletter;

class PrivacyNoticeTest extends TestCase
{
    private const FIELDS = ['privacyTemplate', 'pendingDays', 'unsubscribedDays', 'nameFields', 'askGender', 'operator', 'authority', 'privacyOfficer', 'serverLogDays'];

    private FrontendNewsletter $module;
    private array $before = [];

    protected function setUp(): void
    {
        $this->module = $GLOBALS['fnlTestWire']->modules->get('FrontendNewsletter');
        foreach (self::FIELDS as $name) {
            $this->before[$name] = $this->module->get($name);
            $this->module->set($name, FrontendNewsletter::getDefaultConfig()[$name]);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->before as $name => $value) {
            $this->module->set($name, $value);
        }
    }

    public function testTheSampleTextContainsTheConfiguredPeriods(): void
    {
        $this->module->set('pendingDays', 9);
        $this->module->set('unsubscribedDays', 77);
        $html = $this->module->renderPrivacyNotice();
        $this->assertMatchesRegularExpression('/\b9\b/', $html);
        $this->assertMatchesRegularExpression('/\b77\b/', $html);
    }

    public function testNoPlaceholderIsLeftInTheSampleText(): void
    {
        $this->assertDoesNotMatchRegularExpression('/\{\w+\}/', $this->module->renderPrivacyNotice());
    }

    public function testSentencesThatDoNotApplyLeaveNoEmptyElements(): void
    {
        $this->module->setArray(['nameFields' => '', 'askGender' => '']);
        $without = $this->module->renderPrivacyNotice();
        $this->assertDoesNotMatchRegularExpression('#<(li|p)>\s*</\1>#', $without);
        $this->module->set('nameFields', 'optional');
        $this->assertSame(substr_count($without, '<li>') + 2, substr_count($this->module->renderPrivacyNotice(), '<li>'));
    }

    public function testOwnTextReplacesTheSampleText(): void
    {
        $this->module->set('privacyTemplate', '<p>Own text, {unsubscribeddays} days</p>');
        $this->assertSame('<div class="fnl-privacy"><p>Own text, 30 days</p></div>', $this->module->renderPrivacyNotice());
        $this->module->set('privacyTemplate', '<p>&nbsp;</p>');
        $this->assertStringContainsString('<h3>', $this->module->renderPrivacyNotice(), 'an empty editor uses the sample text');
    }

    public function testValuesOfTheConfigurationAreEscaped(): void
    {
        $this->module->set('operator', "<b>Company</b>\nStreet {pendingdays}");
        $html = $this->module->renderPrivacyNotice();
        $this->assertStringContainsString('&lt;b&gt;Company&lt;/b&gt;<br>', $html);
        $this->assertStringContainsString('Street {pendingdays}', $html, 'values are not searched for placeholders');
    }

    /** Replacement of FrontendForms with this value for every name */
    private function forms(string $value): object
    {
        return new class ($value) {
            public function __construct(private string $value)
            {
            }

            public function getPrivacyContact(string $name): string
            {
                return $this->value;
            }
        };
    }

    public static function contacts(): array
    {
        return [['operator', 'operator'], ['privacyofficer', 'privacyOfficer'], ['authority', 'authority']];
    }

    #[DataProvider('contacts')]
    public function testOwnContactWinsOverFrontendForms(string $name, string $field): void
    {
        $this->module->set($field, " Own \n");
        $this->assertSame('Own', $this->module->getPrivacyContact($name, $this->forms('Forms')));
        $this->module->set($field, '<office@example.com>');
        $this->assertSame('<office@example.com>', $this->module->getPrivacyContact($name, $this->forms('Forms')));
    }

    #[DataProvider('contacts')]
    public function testEmptyContactUsesFrontendForms(string $name, string $field): void
    {
        $this->module->set($field, " \n ");
        $this->assertSame('Forms', $this->module->getPrivacyContact($name, $this->forms('Forms')));
        $this->assertSame('', $this->module->getPrivacyContact($name, $this->forms('')), 'both empty');
        $this->assertSame('', $this->module->getPrivacyContact('unknown', $this->forms('Forms')));
    }

    #[DataProvider('contacts')]
    public function testOldFrontendFormsWithoutTheMethod(string $name, string $field): void
    {
        $this->assertSame('', $this->module->getPrivacyContact($name, new \stdClass()));
        $this->module->set($field, 'Own');
        $this->assertSame('Own', $this->module->getPrivacyContact($name, new \stdClass()));
    }

    public function testOwnDefaultLanguageWinsOverFrontendForms(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        $other = null;
        foreach ($wire->languages ?: [] as $language) {
            $other = $language->isDefault() ? $other : $language;
        }
        if (!$other) {
            $this->markTestSkipped('Needs a website with two languages.');
        }
        $before = $wire->user->language;
        $key = 'operator__' . $other->id;
        $value = $this->module->get($key);
        try {
            $wire->user->language = $other;
            $this->module->setArray(['operator' => 'Default', $key => 'Other']);
            $this->assertSame('Other', $this->module->getPrivacyContact('operator', $this->forms('Forms')));
            $this->module->set($key, ' ');
            $this->assertSame('Default', $this->module->getPrivacyContact('operator', $this->forms('Forms')));
        } finally {
            $wire->user->language = $before;
            $this->module->set($key, $value);
        }
    }

    public function testNoticeUsesFrontendFormsAndEscapes(): void
    {
        $forms = $GLOBALS['fnlTestWire']->modules->get('FrontendForms');
        if (!method_exists($forms, 'getPrivacyContact')) {
            $this->markTestSkipped('Needs FrontendForms 3.2.0.');
        }
        $names = ['input_operator', 'input_privacyofficer', 'input_authority'];
        $before = array_map(fn(string $name) => $forms->get($name), array_combine($names, $names));
        try {
            $forms->setArray(array_fill_keys($names, ''));
            $empty = $this->module->renderPrivacyNotice();
            $forms->setArray(['input_operator' => "<i>A</i> & Co\nStreet", 'input_privacyofficer' => '"Officer"', 'input_authority' => 'Authority']);
            $html = $this->module->renderPrivacyNotice();
        } finally {
            $forms->setArray($before);
        }
        $this->assertStringContainsString('&quot;Officer&quot;', $html);
        $this->assertStringContainsString(' &amp; Co<br>', $html);
        $this->assertStringNotContainsString('<i>', $html);
        $this->assertStringContainsString('<div class="fnl-privacy"><h3>1.', $empty, 'no gap in the numbers');
        $this->assertSame(substr_count($empty, '<h3>') + 2, substr_count($html, '<h3>'), 'no headings without a value');
    }

    public function testLinkInTheNewsletter(): void
    {
        $html = fn(string $body): string => (string)$this->module->createNewsletterMail(['subject' => 'x', 'body' => $body, 'page_id' => 0, 'link_text' => ''],
            ['email' => 'fnl-test@example.com'], 'https://example.com/?u=1', 'https://example.com/?e=1')->bodyHTML;
        $link = 'href="' . $this->module->getPrivacyLinkUrl() . '"';
        $this->assertStringStartsWith('href="http', $link);
        $this->assertStringContainsString('fnl_privacy=1#fnl-link', $link);
        foreach (['<p>Hi</p>', '<p>{privacylink}</p>', '<p>{unsubscribelink}</p>', '<p>{unsubscribelink} {editlink} {privacylink}</p>'] as $body) {
            $this->assertSame(1, substr_count($html($body), $link), $body);
        }
        $this->assertMatchesRegularExpression('#[^>]<br ?/?><a [^>]*e=1"#', $html('<p>Hi</p>'), 'the links are in a line of their own');
        $this->assertMatchesRegularExpression('#e=1".*\\| <a href="[^"]*u=1".*\\| <a ' . preg_quote($link, '#') . '#', $html('<p>Hi</p>'));
        $this->assertStringContainsString($link, $this->module->renderBrowserView(['subject' => 'x', 'body' => '<p>Hi</p>', 'page_id' => 0, 'link_text' => '']));
    }

    public function testNoticeNamesTheContactForRequests(): void
    {
        $this->module->set('operator', "Jane Doe\nTown"); // without an email address
        $contact = strip_tags($this->module->getPrivacyPlaceholders()['contactemail']['value']);
        $this->assertStringContainsString('@', $contact);
        $this->assertMatchesRegularExpression('#</strong> [^<]*' . preg_quote($contact, '#') . '[^<]*</p>#', $this->module->renderPrivacyNotice(false));
    }

    public function testAddressesAreLinkedOnlyWithANewFrontendForms(): void
    {
        $old = new class () {
        };
        $new = new class () {
            public function linkifyText(string $html): string
            {
                return 'linked:' . $html;
            }
        };
        $this->assertSame('<p>a@example.com</p>', $this->module->linkAddresses('<p>a@example.com</p>', $old));
        $this->assertSame('linked:<p>a@example.com</p>', $this->module->linkAddresses('<p>a@example.com</p>', $new));
    }

    public function testLinksOnTheWebsiteButNotInEmailsAndFiles(): void
    {
        $forms = $GLOBALS['fnlTestWire']->modules->get('FrontendForms');
        $this->module->set('operator', "Jane Doe\njane@example.com\nwww.example.com");
        $plain = $this->module->renderPrivacyNotice(false);
        $this->assertStringContainsString('jane@example.com<br>', $plain);
        $this->assertStringNotContainsString('<a', $plain);
        $this->assertStringContainsString('jane@example.com', $this->module->buildPrivacyReport('fnl-test@example.com', [], false, false));
        $this->assertStringEndsWith("jane@example.com\nwww.example.com", $this->module->getPrivacyMailTexts()[1]);

        $html = $this->module->renderPrivacyNotice();
        if (!method_exists($forms, 'linkifyText')) {
            $this->assertSame($plain, $html);
            return;
        }
        $this->module->set('privacyTemplate', '<p>Own text: info@example.com, <a href="https://example.com/a">page</a></p>');
        (new \ReflectionProperty($this->module, 'dialogRendered'))->setValue($this->module, false); // it is output only once per page
        foreach ([$html . $this->module->renderPrivacyNotice(), $this->module->renderPrivacyDialog()] as $text) {
            $this->assertStringContainsString('data-ff-mail=', $text);
            $this->assertStringNotContainsString('info@example.com', $text);
            $this->assertStringContainsString('<a href="https://example.com/a">page</a>', $text);
        }
        $this->assertStringNotContainsString('jane@example.com', $html);
        $this->assertStringContainsString('href="https://www.example.com"', $html);
    }

    public function testTheSamePersonOnlyOnce(): void
    {
        $forms = $GLOBALS['fnlTestWire']->modules->get('FrontendForms');
        if (!method_exists($forms, 'getPrivacyContact')) {
            $this->markTestSkipped('Needs FrontendForms 3.2.0.');
        }
        $person = "Jane Doe\nStreet 5\n1234 Town\njane@example.com";
        $before = $forms->get('input_privacyofficer');
        $count = fn(): int => substr_count($this->module->renderPrivacyNotice(), 'Jane Doe');
        try {
            $forms->set('input_privacyofficer', "jane doe \r\nStreet 5\r\n1234  Town\r\n\r\njane@example.com");
            $this->module->set('operator', $person); // one from the module, one from FrontendForms
            $html = $this->module->renderPrivacyNotice();
            $this->assertSame(1, substr_count(strtolower($html), 'jane doe'));
            $this->assertSame(1, substr_count(strtolower($this->module->getPrivacyMailTexts()[1]), 'jane doe'));
            $this->assertStringEndsWith($person, $this->module->getPrivacyMailTexts()[1]);

            $this->module->set('privacyTemplate', '<p>Text</p>{privacyofficersection}');
            $this->assertStringContainsStringIgnoringCase('jane doe', $this->module->renderPrivacyNotice(), 'the own text does not name the operator');
            $this->module->set('privacyTemplate', '');

            $this->module->set('privacyOfficer', "Jane Doe\nother@example.com");
            $this->assertSame(2, $count(), 'another address is another contact');
        } finally {
            $forms->set('input_privacyofficer', $before);
        }
    }

    public function testEveryFrameworkHasItsDialog(): void
    {
        foreach (['none', 'uikit3', 'bootstrap5', 'bulma1', 'pico2', 'unknown'] as $framework) {
            $file = PrivacyNotice::template($framework . '.json', '/does/not/exist/');
            $this->assertSame(($framework === 'unknown' ? 'none' : $framework) . '.php', basename($file));
            $html = PrivacyNotice::render($file, 'Title', 'Close', '<p>Body</p>');
            $this->assertStringContainsString('id="' . PrivacyNotice::DIALOG_ID . '"', $html);
            $this->assertStringContainsString('data-fnl-modal=', $html);
            $this->assertStringContainsString('<p>Body</p>', $html);
        }
    }

    public function testCopiedSampleIsRenderedLikeTheOriginal(): void
    {
        foreach (['', "Example Ltd\nMain Street 1"] as $operator) {
            $this->module->set('operator', $operator);
            $this->module->set('privacyTemplate', '');
            $original = $this->module->renderPrivacyNotice();
            // CKEditor puts the placeholders outside of a block into a paragraph
            $copy = str_replace(['{operatorsection}{privacyofficersection}', '{authoritysection}'], ["<p>{operatorsection}{privacyofficersection}</p>", "<p>{authoritysection}</p>"], $this->module->getSamplePrivacyTemplate());
            $this->module->set('privacyTemplate', $copy);
            $this->assertSame($original, $this->module->renderPrivacyNotice());
        }
    }
}
