<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * Texts of a page for the body of a newsletter: only content that email programs show, with complete addresses
 *
 * File name: PageTexts.php
 */

use DOMDocument;
use DOMElement;
use DOMXPath;

class PageTexts
{
    /** Removed with their content: email programs block them */
    protected const BLOCKED = ['script', 'style', 'noscript', 'template', 'form', 'button', 'input', 'select', 'textarea', 'iframe', 'object',
        'embed', 'applet', 'video', 'audio', 'canvas', 'svg', 'link', 'meta', 'base'];

    /**
     * HTML of a page field for an email. It has to be purified in addition (event attributes, dangerous addresses).
     * @param string $html
     * @param string $pageUrl complete address of the page, for links like "#more" or "file.pdf"
     * @return string
     */
    public static function clean(string $html, string $pageUrl): string
    {
        if (trim($html) === '') {
            return '';
        }
        $document = new DOMDocument();
        $before = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $xpath = new DOMXPath($document);
        foreach (iterator_to_array($xpath->query('//' . implode('|//', self::BLOCKED) . '|//comment()')) as $node) {
            $node->parentNode?->removeChild($node);
        }
        foreach ($xpath->query('//*[@href or @src or @srcset]') as $element) {
            /** @var DOMElement $element */
            foreach (['href', 'src'] as $name) {
                if ($element->hasAttribute($name)) {
                    $element->setAttribute($name, self::absoluteUrl($element->getAttribute($name), $pageUrl));
                }
            }
            $element->removeAttribute('srcset');
        }
        $body = $document->getElementsByTagName('body')->item(0);
        $result = '';
        foreach ($body ? $body->childNodes : [] as $node) {
            $result .= $document->saveHTML($node);
        }
        return trim($result);
    }

    /**
     * Address with protocol and host
     * @param string $url
     * @param string $pageUrl complete address of the page that contains this address
     * @return string
     */
    public static function absoluteUrl(string $url, string $pageUrl): string
    {
        $url = trim($url);
        if ($url === '' || preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) || !preg_match('#^(https?:)//[^/?\#]+#i', $pageUrl, $match)) {
            return $url;
        }
        $page = preg_replace('/[?#].*$/', '', $pageUrl);
        return match (true) {
            str_starts_with($url, '//') => $match[1] . $url,
            $url[0] === '/' => $match[0] . $url,
            $url[0] === '#', $url[0] === '?' => $page . $url,
            default => self::withoutDots($match[0], (string)preg_replace('#[^/]*$#', '', substr($page, strlen($match[0]))) . $url),
        };
    }

    /**
     * Resolve "./" and "../"
     */
    protected static function withoutDots(string $host, string $path): string
    {
        preg_match('/^([^?#]*)(.*)$/s', $path, $parts);
        $segments = [];
        foreach (explode('/', ltrim($parts[1], '/')) as $segment) {
            if ($segment === '..') {
                array_pop($segments);
            } elseif ($segment !== '.') {
                $segments[] = $segment;
            }
        }
        return $host . '/' . implode('/', $segments) . $parts[2];
    }

    /**
     * Plain text as paragraphs
     * @param string $text
     * @return string HTML
     */
    public static function paragraphs(string $text): string
    {
        $html = '';
        foreach (preg_split('/\R\s*\R/u', trim($text)) ?: [] as $paragraph) {
            if (trim($paragraph) !== '') {
                $html .= '<p>' . preg_replace('/\R/u', '<br>', htmlspecialchars(trim($paragraph), ENT_QUOTES, 'UTF-8')) . '</p>';
            }
        }
        return $html;
    }

    /**
     * Has a text formatter (e.g. Markdown) made HTML of a plain text?
     */
    public static function isHtml(string $text): bool
    {
        return (bool)preg_match('#<(p|br|div|h[1-6]|ul|ol|table|blockquote|a|strong|b|em|i|img)\b[^>]*>#i', $text);
    }

    /**
     * Beginning of a text for the selection
     * @param string $html
     * @param int $length
     * @return string plain text, empty for a text with images only
     */
    public static function preview(string $html, int $length = 220): string
    {
        $text = Rules::plainText(strip_tags((string)preg_replace('#<(br|/p|/h[1-6]|/li|/div|/t[dh])\b[^>]*>#i', '$0 ', $html)));
        $text = trim((string)preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
        return mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length)) . '…' : $text;
    }
}
