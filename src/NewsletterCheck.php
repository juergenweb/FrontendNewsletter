<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * Check before the sending: finds typical mistakes in the HTML of a newsletter. Without ProcessWire.
 *
 * File name: NewsletterCheck.php
 */

class NewsletterCheck
{
    public const ERROR = 'error'; // the newsletter cannot be sent
    public const WARNING = 'warning'; // it can be sent, but the module asks once more
    public const OK = 'ok';

    /** Files from this size on are reported */
    public const LARGE_IMAGE_BYTES = 1048576;

    /**
     * Fingerprint of the content: a test email or a link check counts as long as it stays the same
     * @param array $newsletter row of NewsletterRepository::find()
     * @return string
     */
    public static function hash(array $newsletter): string
    {
        $translations = (array)($newsletter['translations'] ?? []);
        ksort($translations);
        return hash('sha256', (string)json_encode([(string)$newsletter['subject'], (string)$newsletter['body'], (int)$newsletter['page_id'],
            (string)$newsletter['link_text'], $translations], JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * Words in curly brackets that would appear like this in the email, e.g. {fistname}
     * @param string $html
     * @param string[] $known names of the placeholders that are replaced
     * @return string[] with the brackets, every one once
     */
    public static function unknownPlaceholders(string $html, array $known): array
    {
        $html = str_replace(array_map(fn(string $name): string => '{' . $name . '}', $known), ' ', $html); // as in the email: only if no tag is inside
        $text = Rules::plainText(strip_tags(preg_replace('#<(style|script)\b.*?</\1>#is', '', $html) ?? $html));
        preg_match_all('/\{[\p{L}\p{N}_ .-]{1,40}\}/u', $text, $matches);
        return array_values(array_unique($matches[0]));
    }

    /**
     * @param string $html
     * @return array list of ['src' => string, 'alt' => string]
     */
    public static function images(string $html): array
    {
        return array_map(fn(string $tag): array => ['src' => trim(self::attribute($tag, 'src')), 'alt' => trim(self::attribute($tag, 'alt'))], self::tags($html, 'img'));
    }

    /**
     * Has an image no description? The editor writes the file name into an empty one: that does not help anybody.
     * @param array $image see images()
     * @return bool
     */
    public static function isUndescribed(array $image): bool
    {
        return $image['alt'] === '' || $image['alt'] === rawurldecode(basename((string)parse_url($image['src'], PHP_URL_PATH)))
            || (bool)preg_match('#^\S+\.(jpe?g|png|gif|webp)$#i', $image['alt']);
    }

    /**
     * Addresses of the links, without email addresses, phone numbers, jump marks and placeholders
     * @param string $html
     * @return string[] every one once
     */
    public static function links(string $html): array
    {
        $links = array_map(fn(string $tag): string => trim(self::attribute($tag, 'href')), self::tags($html, 'a'));
        return array_values(array_unique(array_filter($links, fn(string $link): bool => $link !== '' && !str_contains($link, '{')
            && !preg_match('/^(#|(mailto|tel|sms|callto|whatsapp|skype|geo|maps):)/i', $link))));
    }

    /** @return string[] opening tags */
    protected static function tags(string $html, string $name): array
    {
        preg_match_all('#<' . $name . '\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>#i', preg_replace('#<!--.*?-->#s', '', $html) ?? $html, $matches);
        return $matches[0];
    }

    protected static function attribute(string $tag, string $name): string
    {
        return preg_match('#\s' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))#i', $tag, $match) ? Rules::plainText(implode('', array_slice($match, 1))) : '';
    }
}
