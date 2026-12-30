<?php

declare(strict_types=1);

use FrontendNewsletter\EmailTemplate;
use PHPUnit\Framework\TestCase;

final class EmailTemplateTest extends TestCase
{
    protected function template(string $css, string $body = '[[BODY]]'): EmailTemplate
    {
        return new EmailTemplate('<html><head><!--[if mso]><style>a.button{color:#999999}</style><![endif]--><style>/* a.button { color: red } */' . $css
            . '@media (max-width: 600px) { a.button { color: #111111 } #x { width: 100% } }</style></head><body>' . $body . '</body></html>');
    }

    public function testLookOfTheButton(): void
    {
        $this->assertSame(EmailTemplate::BUTTON, (new EmailTemplate(''))->button());
        $style = $this->template('#bodycontent a.button { background: #E2BE6A; color: #173226 !important; padding: 13px 28px; display: block } a.button:hover { color: #000 }')->button();
        $this->assertSame('#E2BE6A', $style['background-color']);
        $this->assertSame('#173226', $style['color']);
        $this->assertSame('13px 28px', $style['padding']);
        $this->assertArrayNotHasKey('display', $style);
        $this->assertArrayNotHasKey('border-radius', $style, 'square in the template');
        $this->assertSame('#ec0867', $this->template('.btn a { color: #ec0867 } .btn-primary a { background-color: #ec0867; color: #fff }')->button()['background-color']);
        $outline = $this->template('a.button { border: 2px solid #b5452a; color: #b5452a }')->button();
        $this->assertArrayNotHasKey('background-color', $outline);
        $this->assertSame(EmailTemplate::BUTTON, array_replace(EmailTemplate::BUTTON, $this->template('a.button { background: url(x.png); padding: expression(1) }')->button()), 'only harmless values');
    }

    public function testOwnColor(): void
    {
        $template = $this->template('a.button { border: 2px solid #b5452a; color: #b5452a; padding: 9px 20px }');
        $style = $template->button('#ffcc00');
        $this->assertSame(['#ffcc00', '#1a1a1a', '9px 20px'], [$style['background-color'], $style['color'], $style['padding']]);
        $this->assertArrayNotHasKey('border', $style);
        $this->assertSame('#ffffff', $template->button('#036')['color']);
        $this->assertSame($template->button(), $template->button('red;x'));
    }

    public function testRenderButton(): void
    {
        $html = EmailTemplate::renderButton('https://example.com/?a=1&b="', 'A <b>', EmailTemplate::BUTTON);
        $this->assertSame(2, substr_count($html, 'href="https://example.com/?a=1&amp;b=&quot;"'), 'Outlook and all others');
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('fillcolor="#2a6ebb"', $html);
        $this->assertStringContainsString('filled="f"', EmailTemplate::renderButton('x', 'A', ['border' => '2px solid #b5452a', 'color' => '#b5452a']));
        $this->assertStringContainsString('width:396pt', EmailTemplate::renderButton('x', str_repeat('Long text ', 20), EmailTemplate::BUTTON, 528));
    }

    public function testContentWidth(): void
    {
        $body = '<table class="box" width="100%"><tr><td class="in" style="padding:36px 30px">[[BODY]]</td></tr></table>';
        $this->assertSame(540, $this->template('.box { max-width: 600px }', $body)->contentWidth());
        $this->assertSame(0, $this->template('', $body)->contentWidth());
        $this->assertSame(0, (new EmailTemplate(''))->contentWidth());
    }
}
