<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests;

use FrontendNewsletter\EmailImage;
use FrontendNewsletter\Rules;
use PHPUnit\Framework\TestCase;

class RulesTest extends TestCase
{
    public function testOnlyTheHashOfAConfirmationTokenIsStored(): void
    {
        [$token, $hash] = Rules::createToken();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        $this->assertNotSame($token, $hash);
        $this->assertSame($hash, Rules::hashToken($token));
    }

    public function testUnsubscribeTokenBelongsToOneSubscription(): void
    {
        $token = Rules::unsubscribeToken(42, 'max@example.com', 'key');
        $this->assertSame(42, Rules::subscriptionIdOfToken($token));
        $this->assertTrue(Rules::isUnsubscribeToken($token, 42, 'max@example.com', 'key'));
        $this->assertFalse(Rules::isUnsubscribeToken($token, 43, 'max@example.com', 'key'));
        $this->assertFalse(Rules::isUnsubscribeToken($token, 42, 'eva@example.com', 'key'), 'id used again for somebody else');
        $this->assertFalse(Rules::isUnsubscribeToken($token, 42, 'max@example.com', 'other key'));
        $this->assertFalse(Rules::isUnsubscribeToken(Rules::unsubscribeToken(42, 'max@example.com', ''), 42, 'max@example.com', ''));
    }

    public function testOtherTextsAreNoUnsubscribeToken(): void
    {
        $this->assertSame(0, Rules::subscriptionIdOfToken(''));
        $this->assertSame(0, Rules::subscriptionIdOfToken('42-abc'));
        $this->assertSame(0, Rules::subscriptionIdOfToken(Rules::unsubscribeToken(42, 'max@example.com', 'key') . "\n"));
    }

    public function testEmailsAreComparedInLowerCase(): void
    {
        $this->assertSame('max@example.com', Rules::normalizeEmail(' Max@Example.COM '));
    }

    public function testAnEmptyNameLeavesNoGap(): void
    {
        $this->assertSame('Hello,', Rules::replacePlaceholders('Hello {firstname} {lastname},', ['firstname' => '', 'lastname' => '']));
        $this->assertSame('Hello Max,', Rules::replacePlaceholders('Hello {firstname} {lastname},', ['firstname' => 'Max', 'lastname' => '']));
    }

    public function testInsertedValuesAreNotSearchedForPlaceholders(): void
    {
        $this->assertSame('{email} a@b.at', Rules::replacePlaceholders('{firstname} {email}', ['firstname' => '{email}', 'email' => 'a@b.at']));
    }

    public function testAnEmptyEditorIsNoOwnText(): void
    {
        $this->assertFalse(Rules::hasText('<p>&nbsp;</p>'));
        $this->assertTrue(Rules::hasText('<p>Text</p>'));
    }

    public function testAddressesInEmailsAreComplete(): void
    {
        $this->assertSame('<a href="https://x.at/a/">a</a> <a href="//cdn.at/b">b</a> <a href="mailto:a@b.at">c</a>',
            Rules::emailHtml('<a href="/a/">a</a> <a href="//cdn.at/b">b</a> <a href="mailto:a@b.at">c</a>', 'https://x.at'));
        $this->assertStringContainsString('src="https://x.at/i.jpg"', Rules::emailHtml('<img alt="" src="/i.jpg">', 'https://x.at'));
    }

    public function testImagesAreNeverWiderThanTheScreen(): void
    {
        $style = 'max-width:100%;height:auto;border:0';
        $this->assertSame('<p><img style="' . $style . '" src="a.jpg" width="560" /><img src="b.jpg" style="' . $style . ';width:250px"></p>',
            Rules::emailHtml('<p><img src="a.jpg" width="560" /><img src="b.jpg" style="width:250px"></p>', 'https://x.at'));
    }

    public function testCronState(): void
    {
        $now = 1000000;
        $this->assertSame(Rules::CRON_NONE, Rules::cronState(0, 15, $now));
        $this->assertSame(Rules::CRON_ACTIVE, Rules::cronState($now - 45 * 60, 15, $now));
        $this->assertSame(Rules::CRON_FALLBACK, Rules::cronState($now - 45 * 60 - 1, 15, $now));
        $this->assertSame(Rules::CRON_ACTIVE, Rules::cronState($now - 180, 1, $now), 'at least three minutes');
    }

    public function testSendingMinutes(): void
    {
        $this->assertSame([0, 0, 15, 1485], [Rules::sendingMinutes(0, 10, 15), Rules::sendingMinutes(10, 10, 15),
            Rules::sendingMinutes(11, 10, 15), Rules::sendingMinutes(1000, 10, 15)]);
    }

    public function testGender(): void
    {
        foreach (['Frau', ' w ', 'female', 'Mrs.', 'f', 'Weiblich'] as $text) {
            $this->assertSame(Rules::FEMALE, Rules::gender($text), $text);
        }
        foreach (['Herr', 'm', 'male', 'Mr.', 'm&auml;nnlich', 'Mister'] as $text) {
            $this->assertSame(Rules::MALE, Rules::gender($text), $text);
        }
        foreach (['', 'none', 'divers', 'Firma', '3', 'Herrmann'] as $text) {
            $this->assertSame('', Rules::gender($text), $text);
        }
    }

    public function testListOfSalutations(): void
    {
        $this->assertSame(['f' => 'Frau', 'm' => 'Herr', 't:Familie & Co' => 'Familie & Co'],
            Rules::salutations("Frau\r\n Herr \n\nDivers\nFamilie & Co\nkeine Angabe"));
        $this->assertSame(['f', 't:Ms'], array_keys(Rules::salutations("Mrs\nMs")));
        $this->assertTrue(Rules::isGenderKey('t:Familie & Co'));
        $this->assertSame([], Rules::salutations(''));
        $this->assertSame(['t:Madame', 't:Monsieur'], array_keys(Rules::salutations("Madame\nMonsieur\nnon précisé", 'Non précisé')));
    }

    public function testNeutralTextsAreNoSalutation(): void
    {
        foreach (['Divers', 'divers', 'Keine Angabe', 'keine', 'Not specified', 'Andere', 'Other', '-', ''] as $text) {
            $this->assertTrue(Rules::isNeutralGender($text), $text);
        }
        foreach (['Frau', 'Herr', 'Familie', 'Dr.', 'Firma'] as $text) {
            $this->assertFalse(Rules::isNeutralGender($text), $text);
        }
        $this->assertTrue(Rules::isGenderKey('o12-3') && Rules::isGenderKey('p1044') && Rules::isGenderKey('f'));
        $this->assertFalse(Rules::isGenderKey('Frau') || Rules::isGenderKey('o1') || Rules::isGenderKey("f\n"));
    }

    public function testAnUnknownGenderLeavesNoGap(): void
    {
        $values = ['gender' => '', 'firstname' => 'Max', 'lastname' => 'Doe'];
        $this->assertSame('Hello Doe,', Rules::replacePlaceholders('Hello {gender} {lastname},', $values));
        $this->assertSame('Max, news', Rules::replacePlaceholders('{gender} {firstname}, news', $values));
        $this->assertSame('Hello,', Rules::replacePlaceholders('Hello {gender},', $values));
        $this->assertSame('Hello Ms Doe', Rules::replacePlaceholders('Hello {gender} {lastname}', ['gender' => 'Ms'] + $values));
    }

    public function testViewTokenIsSigned(): void
    {
        $token = Rules::viewToken(12, 1018, 'key');
        $this->assertSame([12, 1018], Rules::readViewToken($token, 'key'));
        $this->assertNull(Rules::readViewToken($token, 'other'));
        $this->assertNull(Rules::readViewToken('13' . substr($token, 2), 'key'));
        $this->assertNull(Rules::readViewToken('', 'key'));
        $this->assertNull(Rules::readViewToken(Rules::viewToken(12, 1018, ''), ''));
    }

    public function testParseDateTime(): void
    {
        $this->assertSame('2026-12-31 09:30:00', date('Y-m-d H:i:s', Rules::parseDateTime('2026-12-31T09:30')));
        $this->assertSame('2026-12-31 09:30:00', date('Y-m-d H:i:s', Rules::parseDateTime('2026-12-31T09:30:15')));
        foreach (['', 'tomorrow', '2026-02-31T09:30', '2026-12-31'] as $value) {
            $this->assertNull(Rules::parseDateTime($value), $value);
        }
    }

    public function testPositionOfImages(): void
    {
        $html = fn(string $body): string => Rules::emailHtml($body, 'https://example.com');
        $right = $html('<p>A <img class="align_right" src="/a.jpg" width="150" />B</p>');
        $this->assertMatchesRegularExpression('#<p>A <img align="right" style="[^"]*float:right[^"]*" class="align_right" src="https://example.com/a.jpg"#', $right);
        $this->assertStringContainsString('max-width:100%', $right);
        $this->assertStringContainsString('align="left"', $html('<p>A <a href="/x"><img src="/a.jpg" style="width:10px" class="hidpi align-left"></a>B</p>'));
        $this->assertStringNotContainsString('align=', $html('<p><img src="/a.jpg" alt="align_right">B</p>'));

        $image = '<a href="https://x"><img class="align_center" src="https://x/a.jpg"></a>';
        $center = preg_replace('#<img[^>]*>#', 'IMG', $html('<p class="x">A <em>b</em>' . $image . ' C</p>'));
        $this->assertSame('<p class="x">A <em>b</em></p><p style="clear:both;text-align:center"><a href="https://x">IMG</a></p><p class="x">C</p>', $center);
        $this->assertSame(1, substr_count($html('<p>' . $image . '&nbsp;</p>'), '<p'), 'no empty paragraphs');
        $nested = $html('<p><strong>A ' . $image . '</strong></p>');
        $this->assertStringStartsWith('<p><strong>A <a', $nested, 'not split inside of other tags');
        $this->assertStringContainsString('margin:0 auto', $nested);

        $figure = $html('<figure class="align_right"><img src="/a.jpg" width="150"><figcaption>Text</figcaption></figure><figure><img src="/b.jpg"></figure>');
        $this->assertMatchesRegularExpression('#^<table [^>]*align="right" width="150" style="float:right.*Text</div></td></tr></table><figure>#s', $figure);
        $this->assertTrue(Rules::hasFloatingImage('<figure class="align_left">'));
        $this->assertFalse(Rules::hasFloatingImage('<p>align_left <img class="align_center" src="a"></p>'));
    }

    public function testImagesAreFlushWithTheTextInOutlook(): void
    {
        $html = fn(string $body): string => Rules::emailHtml($body, 'https://example.com', 528);
        $wide = $html('<p><img class="align_left" src="/a.jpg" width="560" height="280">B</p>');
        $this->assertStringNotContainsString('align="left"', $wide);
        $this->assertStringNotContainsString('float', $wide);
        $this->assertStringStartsWith('<p style="clear:both;text-align:left"><img ', $wide);
        $this->assertStringContainsString('width="528" height="264"', $wide, 'not wider than the text');
        $this->assertStringEndsWith('</p><p>B</p>', $wide);
        $this->assertStringContainsString('text-align:right', $html('<p><img class="align_right" src="/a.jpg" width="500"></p>'));
        $this->assertStringContainsString('width="100%"', $html('<p><img src="/a.jpg" width="100%"></p>'));

        $small = $html('<p><a href="/x"><img class="align_left" src="/a.jpg" width="250"></a>B</p>');
        $this->assertMatchesRegularExpression('#^<!--\[if mso\]><table [^>]*align="left" style="mso-table-lspace:0;[^>]*><tr><td[^>]*><!\[endif\]--><a href="[^"]*"><img style="[^"]*float:left[^>]*></a><!--\[if mso\]></td></tr></table><!\[endif\]--><p>B</p>$#', $small);
        $this->assertSame(1, substr_count($small, 'align="left"'), 'only the table for Outlook');

        $figure = $html('<figure class="align_left"><img src="/a.jpg" width="560"><figcaption>Text</figcaption></figure>');
        $this->assertStringNotContainsString('align="left"', $figure);
        $this->assertStringContainsString('width="528"', $figure);
    }

    public function testOriginalsOfCopies(): void
    {
        foreach (['a.b.1120x0-fnl.jpg' => ['a.b.jpg', false], 'a.1120x0-fnl-webp.png' => ['a.webp', false], 'a-fnl-webp.jpg' => ['a.webp', true],
            'a-fnl-webp.-cropx1y2.400x0-is-hidpi.jpg' => ['a.webp', true], 'a.jpg' => ['', false], 'a.560x0-is.jpg' => ['', false],
            '../a.1120x0-fnl.jpg' => ['', false]] as $file => $original) {
            $this->assertSame($original, EmailImage::original($file), $file);
        }
    }

    public function testDisplayWidthOfImages(): void
    {
        $width = fn(string $size, int $w, int $h): int => EmailImage::displayWidth($size, $w, $h);
        $this->assertSame([560, 560, 373, 300], [$width('full', 3000, 2000), $width('full', 2000, 2000), $width('full', 2000, 3000), $width('full', 300, 200)]);
        $this->assertSame([250, 150, 560], [$width('half', 2000, 3000), $width('small', 2000, 3000), $width('full', 0, 0)], 'only the full width has a limit for the height');
    }

    public function testNamesWithWebAddresses(): void
    {
        foreach (['jetzt auf www.example.com', 'WWW .example', 'example.com', 'Gewinn auf x-y.at, los', 'https://example', 'a@b', "Max\nexample.com"] as $name) {
            $this->assertTrue(Rules::hasWebAddress($name), $name);
            $this->assertSame('', Rules::safeName($name), $name);
        }
        foreach (['' => '', 'Max' => 'Max', 'Dr. Max' => 'Dr. Max', 'Dr.Max' => 'Dr. Max', 'J.R.R.' => 'J.R.R.', "O'Neill-Müller" => "O'Neill-Müller",
            'Sankt.Pölten' => 'Sankt. Pölten', 'Seite.Com' => 'Seite. Com', 'Seite.COM' => 'Seite. COM', 'Max jun.' => 'Max jun.'] as $name => $safe) {
            $this->assertFalse(Rules::hasWebAddress($name), $name);
            $this->assertSame($safe, Rules::safeName($name));
        }
    }

    public function testVisitorNetwork(): void
    {
        foreach (['', '127.0.0.1', '192.168.1.5', '10.0.0.1', '::1', 'fe80::1', 'unknown'] as $ip) {
            $this->assertSame('', Rules::visitorNetwork($ip), $ip);
        }
        $this->assertSame('8.8.8.8', Rules::visitorNetwork('8.8.8.8'));
        $this->assertSame(Rules::visitorNetwork('2a02:8388:1:2::1'), Rules::visitorNetwork('2a02:8388:1:2:ffff::9'));
        $this->assertNotSame(Rules::visitorNetwork('2a02:8388:1:2::1'), Rules::visitorNetwork('2a02:8388:1:3::1'));
    }
}
