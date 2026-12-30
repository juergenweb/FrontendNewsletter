<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Unit;

use FrontendNewsletter\PageTexts;
use PHPUnit\Framework\TestCase;

class PageTextsTest extends TestCase
{
    private const PAGE = 'https://x.at/shop/menu/';

    public function testAddressesAreComplete(): void
    {
        foreach (['/a/' => 'https://x.at/a/', '//cdn.at/b.jpg' => 'https://cdn.at/b.jpg', '#top' => self::PAGE . '#top', 'c.pdf' => self::PAGE . 'c.pdf',
            '../d/?e=1' => 'https://x.at/shop/d/?e=1', './f' => self::PAGE . 'f', '../../../g' => 'https://x.at/g', 'mailto:a@b.at' => 'mailto:a@b.at',
            'tel:+43' => 'tel:+43', 'http://y.at/' => 'http://y.at/', '' => ''] as $url => $expected) {
            $this->assertSame($expected, PageTexts::absoluteUrl((string)$url, self::PAGE), (string)$url);
        }
    }

    public function testBlockedContentIsRemovedWithItsText(): void
    {
        $html = PageTexts::clean('<p>Grüße &amp; <b>mehr</b></p><script>alert(1)</script><form><label>Name</label><button>Send</button></form><!-- x -->'
            . '<iframe src="https://youtube.com/embed/1">video</iframe><p><a href="/a/">a</a><img src="/i.jpg" srcset="/i2.jpg 2x" alt=""></p>', self::PAGE);
        $this->assertSame('<p>Grüße &amp; <b>mehr</b></p><p><a href="https://x.at/a/">a</a><img src="https://x.at/i.jpg" alt=""></p>',
            html_entity_decode(str_replace('&amp;', '&amp;amp;', $html), ENT_NOQUOTES, 'UTF-8'));
        $this->assertSame('', PageTexts::clean(' ', self::PAGE));
    }

    public function testPlainTextBecomesParagraphs(): void
    {
        $this->assertSame('<p>a &lt;b&gt;<br>c</p><p>d</p>', PageTexts::paragraphs("a <b>\r\nc\n\n \nd\n"));
    }

    public function testPreview(): void
    {
        $this->assertSame('Title Text & more', PageTexts::preview("<h2>Title</h2><p>Text &amp;\n<b>more</b></p>"));
        $this->assertSame('aaa…', PageTexts::preview('<p>' . str_repeat('a', 10) . '</p>', 3));
        $this->assertSame('', PageTexts::preview('<p><img src="a.jpg" alt=""></p>'));
    }
}
