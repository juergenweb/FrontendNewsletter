<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Unit;

use FrontendNewsletter\LinkChecker;
use FrontendNewsletter\NewsletterCheck;
use PHPUnit\Framework\TestCase;

class NewsletterCheckTest extends TestCase
{
    public function testUnknownPlaceholders(): void
    {
        $find = fn(string $html): array => NewsletterCheck::unknownPlaceholders($html, ['firstname', 'email']);
        $this->assertSame(['{fistname}', '{Email}'], $find('<p>Hi {firstname} {fistname} {Email} {fistname}</p>'));
        $this->assertSame(['{firstname}'], $find('<p>{first<b>name</b>}</p>'), 'formatting inside: is not replaced');
        $this->assertSame([], $find('<style>p {color:red}</style><p title="{x}">{email} {} { <b>a</b>, b }</p>'));
        $this->assertSame(['{Straße 1}'], $find('{Stra&szlig;e 1}'));
    }

    public function testImagesAndLinks(): void
    {
        $this->assertSame([['src' => '/a.jpg?x=1&y=2', 'alt' => ''], ['src' => 'b.jpg', 'alt' => 'A > B']],
            NewsletterCheck::images('<img src="/a.jpg?x=1&amp;y=2"><img alt="A > B" src=\'b.jpg\'/><!-- <img src="c.jpg"> -->'));
        $this->assertSame(['https://a.at/?a=1&b=2', 'www.b.at'],
            NewsletterCheck::links('<a href="https://a.at/?a=1&amp;b=2">1</a><a class="x" href="https://a.at/?a=1&amp;b=2">2</a><a href="www.b.at">3</a><a href="#x"></a><a href="mailto:a@b.at"></a><a href="{x}"></a><a name="y"></a><abbr href="z"></abbr>'));
    }

    public function testUndescribedImages(): void
    {
        foreach (['' => true, 'my photo.jpg' => true, 'photo.1120x0-fnl.JPG' => true, 'Our team' => false, 'Version 2.0' => false] as $alt => $missing) {
            $this->assertSame($missing, NewsletterCheck::isUndescribed(['src' => '/site/my%20photo.jpg?x', 'alt' => $alt]), $alt);
        }
    }

    public function testHashOnlyDependsOnTheContent(): void
    {
        $row = ['id' => 1, 'subject' => 'a', 'body' => 'b', 'page_id' => '3', 'link_text' => '', 'translations' => [5 => ['body' => 'x'], 2 => ['body' => 'y']]];
        $hash = NewsletterCheck::hash($row);
        $this->assertSame($hash, NewsletterCheck::hash(['id' => 2, 'page_id' => 3, 'updated_at' => 'x', 'translations' => array_reverse($row['translations'], true)] + $row));
        foreach (['subject' => 'x', 'body' => 'x', 'page_id' => 4, 'link_text' => 'x', 'translations' => []] as $name => $value) {
            $this->assertNotSame($hash, NewsletterCheck::hash([$name => $value] + $row), $name);
        }
    }

    public function testInternalServersAreNotOpened(): void
    {
        foreach (['127.0.0.1', '10.1.2.3', '192.168.0.1', '172.16.0.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '224.0.0.1', '::1', 'fe80::1', 'fd00::1', '::ffff:127.0.0.1', '2002:7f00:1::', '64:ff9b::7f00:1', 'x'] as $ip) {
            $this->assertFalse(LinkChecker::isPublicIp($ip), $ip);
        }
        foreach (['93.184.215.14', '8.8.8.8', '2606:4700:4700::1111'] as $ip) {
            $this->assertTrue(LinkChecker::isPublicIp($ip), $ip);
        }
        $this->assertSame(['http://127.0.0.1/' => 'unreachable', 'http://[::1]/' => 'unreachable', 'www.a.at' => 'invalid', 'ftp://a.at/' => 'invalid', 'http://127.0.0.1:81/' => 'unreachable'],
            (new LinkChecker('www.example.com'))->check(['http://127.0.0.1/', 'http://[::1]/', 'www.a.at', 'ftp://a.at/', 'http://127.0.0.1:81/']));
    }
}
