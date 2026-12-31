<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * Rules without database and ProcessWire: tokens, email addresses, placeholders.
 *
 * File name: Rules.php
 */

class Rules
{
    public const FEMALE = 'f'; // stored instead of the text: every newsletter uses the language of its recipient
    public const MALE = 'm';

    /** Text flows around an image only if at least this many pixels are left next to it */
    protected const MIN_TEXT_WIDTH = 160;
    /** Everything after it begins below the images. The attribute is for Outlook. */
    public const CLEAR = '<div style="clear:both;font-size:0;line-height:0"><br clear="all"></div>';
    public const NOT_SPECIFIED = 'none'; // only in the form, nothing is stored

    public const CRON_ACTIVE = 'active'; // the cron job runs
    public const CRON_FALLBACK = 'fallback'; // it ran, but not any more: LazyCron does the work
    public const CRON_NONE = 'none'; // it never ran: LazyCron does the work

    /**
     * Does the real cron job run?
     * @param int $lastRun timestamp, 0: never
     * @param int $intervalMinutes minutes between two batches (a webcron may be called in this interval only)
     * @param int $now
     * @return string CRON_ACTIVE, CRON_FALLBACK or CRON_NONE
     */
    public static function cronState(int $lastRun, int $intervalMinutes, int $now): string
    {
        if ($lastRun <= 0) {
            return self::CRON_NONE;
        }
        return $now - $lastRun <= max(3, 3 * $intervalMinutes) * 60 ? self::CRON_ACTIVE : self::CRON_FALLBACK;
    }

    /**
     * Minutes until the last of these emails is sent, if the first batch starts now
     * @param int $emails
     * @param int $batchSize
     * @param int $intervalMinutes
     * @return int
     */
    public static function sendingMinutes(int $emails, int $batchSize, int $intervalMinutes): int
    {
        return $emails > 0 ? ((int)ceil($emails / max(1, $batchSize)) - 1) * $intervalMinutes : 0;
    }

    /**
     * New random token of a confirmation link
     * @return array [token for the link, hash for the database]
     */
    public static function createToken(): array
    {
        $token = bin2hex(random_bytes(32));
        return [$token, self::hashToken($token)];
    }

    /**
     * Only the hash of a token is stored: a leaked database does not contain usable links
     * @param string $token
     * @return string 64 hex characters
     */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Token of the unsubscribe link: signed, not stored. So every newsletter can contain the link of its recipient.
     * The address is part of the signature: if the id is ever used again after the data was deleted, the link of an
     * old newsletter does not fit the new subscriber.
     * @param int $subscriptionId
     * @param string $email
     * @param string $key secret key of the module
     * @return string "id-signature"
     */
    public static function unsubscribeToken(int $subscriptionId, string $email, string $key): string
    {
        return $subscriptionId . '-' . hash_hmac('sha256', 'unsubscribe:' . $subscriptionId . ':' . self::normalizeEmail($email), $key);
    }

    /**
     * Id in an unsubscribe token, not checked yet (see isUnsubscribeToken())
     * @param string $token
     * @return int 0 if it is no such token
     */
    public static function subscriptionIdOfToken(string $token): int
    {
        return preg_match('/^([1-9]\d{0,9})-[a-f0-9]{64}$/D', $token, $match) ? (int)$match[1] : 0;
    }

    /**
     * Does the token belong to this subscription?
     * @param string $token
     * @param int $subscriptionId
     * @param string $email
     * @param string $key secret key of the module
     * @return bool
     */
    public static function isUnsubscribeToken(string $token, int $subscriptionId, string $email, string $key): bool
    {
        return $key !== '' && hash_equals(self::unsubscribeToken($subscriptionId, $email, $key), $token);
    }

    /**
     * Token of the personal link with which subscribers change their data. It differs from the unsubscribe token.
     * @param int $subscriptionId
     * @param string $email
     * @param string $key secret key of the module
     * @return string
     */
    public static function editToken(int $subscriptionId, string $email, string $key): string
    {
        return $subscriptionId . '-' . hash_hmac('sha256', 'edit:' . $subscriptionId . ':' . self::normalizeEmail($email), $key);
    }

    /**
     * @see isUnsubscribeToken()
     */
    public static function isEditToken(string $token, int $subscriptionId, string $email, string $key): bool
    {
        return $key !== '' && hash_equals(self::editToken($subscriptionId, $email, $key), $token);
    }

    /**
     * Token of the link "View in browser": signed, so that nobody can guess the newsletters of others. It is the same
     * for all recipients with the same language and says nothing about the person.
     * @param int $newsletterId
     * @param int $languageId
     * @param string $key secret key of the module
     * @return string "newsletter-language-signature"
     */
    public static function viewToken(int $newsletterId, int $languageId, string $key): string
    {
        return $newsletterId . '-' . $languageId . '-' . hash_hmac('sha256', 'view:' . $newsletterId . ':' . $languageId, $key);
    }

    /**
     * @param string $token
     * @param string $key secret key of the module
     * @return int[]|null [id of the newsletter, id of the language], null if the token is not valid
     */
    public static function readViewToken(string $token, string $key): ?array
    {
        if ($key === '' || !preg_match('/^([1-9]\d{0,9})-(\d{1,10})-[a-f0-9]{64}$/D', $token, $match)) {
            return null;
        }
        return hash_equals(self::viewToken((int)$match[1], (int)$match[2], $key), $token) ? [(int)$match[1], (int)$match[2]] : null;
    }

    /**
     * A point in time from the form field datetime-local
     * @param string $value e.g. 2026-12-31T09:30
     * @return int|null timestamp, null if it is no valid date
     */
    public static function parseDateTime(string $value): ?int
    {
        $date = \DateTime::createFromFormat('!Y-m-d\TH:i', substr($value, 0, 16));
        $errors = \DateTime::getLastErrors();
        return $date && (!$errors || !$errors['warning_count']) ? $date->getTimestamp() : null;
    }

    /**
     * Email address as it is stored and compared: without spaces around it, in lower case
     * @param string $email
     * @return string
     */
    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email), 'UTF-8');
    }

    /**
     * Does a name contain a web address? The name is part of the confirmation email: nobody should be able to send
     * advertising to others with it. A dot between a word and a capital letter is an abbreviation, e.g. "Dr.Max".
     * @param string $name
     * @return bool
     */
    public static function hasWebAddress(string $name): bool
    {
        return !preg_match(self::NAME_PATTERN, $name);
    }

    /** Names without a web address, also used as rule of the forms */
    public const NAME_PATTERN = '~^(?!.*(?:[wW]{3}\s*\.|://|@|[\p{L}\p{N}-]\.\p{Ll}{2,}))~us';

    /**
     * Name of a registration for the emails. Email programs turn "word.word" into a link, "word. word" stays a text.
     * @param string $name
     * @return string '' for a web address
     */
    public static function safeName(string $name): string
    {
        return self::hasWebAddress($name) ? '' : (preg_replace('/(?<=[\p{L}\p{N}])\.(?=\p{L}{2,})/u', '. ', $name) ?? '');
    }

    /**
     * Part of an IP address that is counted: one connection has a whole /64 network with IPv6
     * @param string $ip
     * @return string '' for addresses that say nothing about the visitor (local network, proxy of the website)
     */
    public static function visitorNetwork(string $ip): string
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return '';
        }
        return str_contains($ip, ':') ? bin2hex(substr((string)inet_pton($ip), 0, 8)) : $ip;
    }

    /**
     * Does the second contact (name, address, email, phone in lines) say nothing new compared to the first one?
     * Empty lines, spaces and upper/lower case do not matter; an additional line with a single word (the country) is
     * ignored. Any other additional line, e.g. another email address or a name, makes it a different contact.
     * @param string $shown
     * @param string $other
     * @return bool
     */
    public static function sameContact(string $shown, string $other): bool
    {
        $lines = function (string $text): array {
            $lines = array_map(fn(string $line): string => mb_strtolower((string)preg_replace('/[\s\x{00A0}]+/u', '', $line)), preg_split('/\R/u', trim($text)) ?: []);
            return array_values(array_filter($lines, fn(string $line): bool => $line !== ''));
        };
        $a = $lines($shown);
        $b = $lines($other);
        if (!$a || !$b || $a[0] !== $b[0]) {
            return false;
        }
        foreach (preg_split('/\R/u', trim($other)) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && !in_array($lines($line)[0] ?? '', $a, true) && !preg_match('/^\p{L}+$/u', $line)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Key of an email address to find variants of the same mailbox: lower case, without a sub-address after "+"
     * (max+test@example.com), for Gmail also without the dots in the local part and with googlemail.com as gmail.com
     * @param string $email
     * @return string '' for an address without "@"
     */
    public static function emailKey(string $email): string
    {
        $email = self::normalizeEmail($email);
        $at = mb_strrpos($email, '@');
        if (!$at) {
            return '';
        }
        $local = mb_substr($email, 0, $at);
        $domain = mb_substr($email, $at + 1);
        $plus = mb_strpos($local, '+');
        if ($plus) {
            $local = mb_substr($local, 0, $plus);
        }
        if ($domain === 'googlemail.com') {
            $domain = 'gmail.com';
        }
        return ($domain === 'gmail.com' ? str_replace('.', '', $local) : $local) . '@' . $domain;
    }

    /**
     * Gender in a text like "Frau", "Mr" or "w", e.g. from a field of the user template or an import file
     * @param string $text
     * @return string FEMALE, MALE or '' if it says something else
     */
    public static function gender(string $text): string
    {
        $text = mb_strtolower(trim(strip_tags(self::plainText($text)), " \t\n\r."), 'UTF-8');
        return match (true) {
            (bool)preg_match('/^(f|w|frau|fr|weiblich|female|woman|miss|ms|mrs)$/u', $text) => self::FEMALE,
            (bool)preg_match('/^(m|mann|herr|hr|männlich|maennlich|male|man|mister|mr)$/u', $text) => self::MALE,
            default => '',
        };
    }

    /**
     * Is it a stored value of the salutation? FEMALE, MALE, "o<field>-<option>", "p<page>" or "t:<text>"
     * @param string $key
     * @return bool
     */
    public static function isGenderKey(string $key): bool
    {
        return (bool)preg_match('/^(f|m|o\d{1,10}-\d{1,10}|p\d{1,10}|t:[^\r\n]{1,60})$/Du', $key);
    }

    /**
     * Texts that are no salutation, e.g. "Divers" or "Keine Angabe": "Hello Divers Smith" would be wrong
     * @param string $text
     * @param string $notSpecified text for "Not specified" in the language of $text
     * @return bool
     */
    public static function isNeutralGender(string $text, string $notSpecified = ''): bool
    {
        $lower = fn(string $value): string => mb_strtolower(trim(self::plainText($value), " \t\n\r.-–"), 'UTF-8');
        $plain = $lower($text);
        return $plain === '' || $plain === $lower($notSpecified)
            || preg_match('/^(none|kein\w*( angaben?| anrede)?|ohne( angaben?| anrede)?|nicht angegeben|not specified|prefer not to say|unbekannt|unknown)$/u', $plain)
            || preg_match('/^(d|x|divers\w*|non-?binary|nicht-?binär|inter\w*|other|andere\w*|sonstige\w*|neutral)$/u', $plain);
    }

    /**
     * Selection of the salutation from a text with one entry per line. Entries like "Not specified" are left out: the
     * form has its own option for it.
     * @param string $text
     * @param string $notSpecified text of this option
     * @return array stored value => text
     */
    public static function salutations(string $text, string $notSpecified = ''): array
    {
        $result = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = mb_substr(trim($line), 0, 60);
            if (!self::isNeutralGender($line, $notSpecified)) {
                $gender = self::gender($line);
                $result[$gender !== '' && !isset($result[$gender]) ? $gender : 't:' . $line] = $line;
            }
        }
        return $result;
    }

    /**
     * Has the text of a newsletter any content?
     * @param string $html
     * @return bool
     */
    public static function hasContent(string $html): bool
    {
        return self::hasText($html) || str_contains($html, '<img');
    }

    /**
     * Replace placeholders like {firstname} in a text. An empty name is removed together with the space
     * in front of it: "Hello {firstname}," gives "Hello,".
     * @param string $text
     * @param array $values name => value (values are inserted as they are)
     * @return string
     */
    public static function replacePlaceholders(string $text, array $values): string
    {
        if (array_key_exists('gender', $values) && (string)$values['gender'] === '') {
            $text = preg_replace(['/\{gender\}[ \t]+/u', '/[ \t]*\{gender\}/u'], '', $text) ?? $text; // also at the beginning
        }
        foreach (['firstname', 'lastname'] as $name) {
            if (array_key_exists($name, $values) && (string)$values[$name] === '') {
                $text = preg_replace('/[ \t]*\{' . $name . '\}/u', '', $text) ?? $text;
            }
        }
        $pairs = [];
        foreach ($values as $name => $value) {
            $pairs['{' . $name . '}'] = (string)$value;
        }
        return $pairs ? strtr($text, $pairs) : $text; // strtr: inserted values are not searched again
    }

    /**
     * Position of an image or figure in the editor: it is only saved as a class of ProcessWire
     * @param string $tag opening tag
     * @return string left, center, right or ''
     */
    protected static function alignment(string $tag): string
    {
        return preg_match('#\sclass=["\'][^"\']*\balign[_-](left|center|right)\b#i', $tag, $match) ? strtolower($match[1]) : '';
    }

    /**
     * Does text flow around an image?
     * @param string $html
     * @return bool
     */
    public static function hasFloatingImage(string $html): bool
    {
        return (bool)preg_match('#<(?:img|figure)\b[^>]*\sclass=["\'][^"\']*\balign[_-](?:left|right)\b#i', $html);
    }

    /**
     * Emails have no style sheet for the classes of the editor: write the position to the images themselves. Outlook for
     * Windows knows neither float nor margin:auto, it needs the attribute "align" and a centered paragraph. Next to
     * aligned images and tables it leaves a gap on both sides, which only a table can switch off (mso-table-lspace).
     * @param string $html
     * @param int $width width of the text in pixels
     * @return string
     */
    protected static function alignImages(string $html, int $width): string
    {
        $css = ['left' => 'float:left;margin:4px 16px 8px 0', 'right' => 'float:right;margin:4px 0 8px 16px', 'center' => 'clear:both;margin:0 auto 16px'];
        $gap = ['left' => 'mso-table-lspace:0;mso-table-rspace:12pt', 'right' => 'mso-table-lspace:12pt;mso-table-rspace:0', 'center' => 'mso-table-lspace:0;mso-table-rspace:0'];
        // no space for text next to it: aligned, but nothing flows around
        $isWide = fn(string $tag): bool => self::imageWidth($tag) > $width - self::MIN_TEXT_WIDTH;

        // images with a caption: a table is the only block that Outlook lets text flow around
        $html = preg_replace_callback('#(<figure\b[^>]*>)(.*?)</figure>#is', function (array $match) use ($css, $gap, $isWide): string {
            $align = self::alignment($match[1]);
            if ($align === '') {
                return $match[0];
            }
            $content = preg_replace(['#<figcaption\b[^>]*>#i', '#</figcaption>#i'], ['<div style="font-size:12px;line-height:1.4;color:#666666">', '</div>'], $match[2]);
            $width = preg_match('#<img\b[^>]*\swidth=["\']?(\d+)#i', $content, $size) ? ' width="' . $size[1] . '"' : '';
            if ($align !== 'center' && $isWide($content)) {
                return '<table role="presentation" border="0" cellpadding="0" cellspacing="0"' . ($align === 'right' ? ' align="right"' : '') . $width . ' style="clear:both;margin:0 0 16px ' . ($align === 'right' ? 'auto' : '0')
                    . ';' . $gap[$align] . ';width:' . $size[1] . 'px;min-width:0;max-width:100%"><tr><td style="text-align:left">' . trim($content) . '</td></tr></table>';
            }
            // the size also as a style: email templates make all tables as wide as the email
            return '<table role="presentation" border="0" cellpadding="0" cellspacing="0" align="' . $align . '"' . $width . ' style="' . $css[$align]
                . ';' . $gap[$align] . ';width:' . ($size ? $size[1] . 'px' : 'auto') . ';min-width:0;max-width:100%"><tr><td style="text-align:' . ($align === 'center' ? 'center' : 'left') . '">' . trim($content) . '</td></tr></table>';
        }, $html) ?? $html;

        // centered and wide images: a paragraph of their own; images at the beginning of a paragraph: a table for Outlook
        $html = preg_replace_callback('#(<p\b[^>]*>)(.*?)</p>#is', function (array $match) use ($gap, $isWide): string {
            $parts = preg_split('#((?:<a\b[^>]*>\s*)?<img\b[^>]*>(?:\s*</a>)?)#i', $match[2], -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
            $result = $open = '';
            foreach ($parts as $index => $part) {
                $align = $index % 2 ? self::alignment(substr($part, (int)stripos($part, '<img'))) : '';
                $canSplit = $align !== '' && self::isBalanced($open) && self::isBalanced($part);
                if ($canSplit && ($align === 'center' || $isWide($part))) {
                    $result .= self::paragraph($match[1], $open) . '<p style="clear:both;text-align:' . $align . '">' . $part . '</p>';
                    $open = '';
                } elseif ($canSplit && !self::hasContent($open)) {
                    $result .= '<!--[if mso]><table role="presentation" border="0" cellpadding="0" cellspacing="0" align="' . $align . '" style="' . $gap[$align] . '"><tr><td style="padding:0 0 6pt 0"><![endif]-->'
                        . $part . '<!--[if mso]></td></tr></table><![endif]-->';
                    $open = '';
                } else {
                    $open .= $part;
                }
            }
            return $result === '' ? $match[0] : $result . self::paragraph($match[1], $open);
        }, $html) ?? $html;

        return preg_replace_callback('#(<td style="padding:0 0 6pt 0"><!\[endif\]-->(?:<a\b[^>]*>\s*)?)?(<img\b[^>]*>)#i', function (array $match) use ($css, $isWide): string {
            [, $table, $image] = $match;
            $align = self::alignment($image);
            if ($align === '') {
                return $match[0];
            }
            $isBlock = $align === 'center' || $isWide($image);
            $style = $isBlock ? 'display:block;margin:' . ['left' => '0', 'center' => '0 auto', 'right' => '0 0 0 auto'][$align] : $css[$align];
            $image = preg_replace('#(\sstyle=["\'])#i', '${1}' . $style . ';', $image, 1, $count);
            return $table . '<img' . ($isBlock || $table !== '' ? '' : ' align="' . $align . '"') . ($count ? '' : ' style="' . $style . '"') . substr($image, 4);
        }, $html) ?? $html;
    }

    /** Width of the first image in pixels, 0 if unknown */
    protected static function imageWidth(string $html): int
    {
        return preg_match('#<img\b[^>]*\swidth=["\']?(\d+)(?![\d%])#i', $html, $match) ? (int)$match[1] : 0;
    }

    /**
     * Images not wider than the text: Outlook for Windows ignores max-width and would make the whole email wider
     * @param string $tag
     * @param int $width
     * @return string
     */
    protected static function limitWidth(string $tag, int $width): string
    {
        $current = self::imageWidth($tag);
        if ($current <= $width) {
            return $tag;
        }
        $tag = preg_replace('#(\swidth=["\']?)\d+#i', '${1}' . $width, $tag, 1) ?? $tag;
        return preg_replace_callback('#(\sheight=["\']?)(\d+)(?![\d%])#i', fn(array $match): string => $match[1] . round((int)$match[2] * $width / $current), $tag, 1) ?? $tag;
    }

    /** Paragraph with a part of the text, '' if there is nothing in it */
    protected static function paragraph(string $tag, string $html): string
    {
        return self::hasContent($html) ? $tag . trim($html) . '</p>' : '';
    }

    /** Is every tag closed again, so that a paragraph can be split here? */
    protected static function isBalanced(string $html): bool
    {
        return preg_match_all('#<(?!/|br\b|img\b|hr\b|wbr\b|!)[a-z]#i', $html) === preg_match_all('#</[a-z]#i', $html);
    }

    /**
     * HTML of the editor for an email: links and images with the full address, images not wider than the email
     * @param string $html
     * @param string $host e.g. https://www.example.com (without a slash at the end)
     * @param int $width width of the text in the email template in pixels
     * @return string
     */
    public static function emailHtml(string $html, string $host, int $width = 560): string
    {
        $html = preg_replace_callback('#<img\b[^>]*>#i', fn(array $match): string => self::limitWidth($match[0], $width), $html) ?? $html;
        $html = self::alignImages($html, $width);
        $html = preg_replace('#(<[a-z][^>]*\s(?:href|src)=["\'])/(?!/)#i', '${1}' . $host . '/', $html) ?? $html;
        // never wider than the screen, also if the editor has written its own style (e.g. a width)
        return preg_replace_callback('#<img\b[^>]*>#i', function (array $match): string {
            $style = 'max-width:100%;height:auto;border:0';
            $image = preg_replace('#(\sstyle=["\'])#i', '${1}' . $style . ';', $match[0], 1, $count);
            return $count ? $image : '<img style="' . $style . '"' . substr($match[0], 4);
        }, $html) ?? $html;
    }

    /**
     * Does an HTML text (from an editor) contain any visible text? "<p>&nbsp;</p>" does not.
     * @param string $html
     * @return bool
     */
    public static function hasText(string $html): bool
    {
        return trim(str_replace("\u{00A0}", ' ', self::plainText(strip_tags($html)))) !== '';
    }

    /**
     * Decode HTML entities to plain text (translations of ProcessWire are entity encoded)
     * @param string $text
     * @return string
     */
    public static function plainText(string $text): string
    {
        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
