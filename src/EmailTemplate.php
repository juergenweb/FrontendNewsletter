<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * Reads the look of the button and the width of the text from an email template of FrontendForms. The template itself
 * is never changed.
 *
 * File name: EmailTemplate.php
 */

class EmailTemplate
{
    /** Look of the button if the template has none */
    public const BUTTON = ['background-color' => '#2a6ebb', 'color' => '#ffffff', 'padding' => '10px 20px', 'border-radius' => '4px', 'font-weight' => 'bold'];

    protected const BUTTON_PROPERTIES = ['background-color', 'color', 'padding', 'border', 'border-top', 'border-right', 'border-bottom', 'border-left',
        'border-color', 'border-radius', 'font-weight', 'font-family', 'font-size', 'line-height', 'letter-spacing', 'text-transform'];

    protected string $html;
    /** @var array [[selector, [property => value]], ...] without media queries */
    protected array $rules;

    public function __construct(string $html)
    {
        $this->html = $html;
        $this->rules = self::parseCss($html);
    }

    /**
     * Style of the button: rule for "a.button", otherwise for ".btn-primary a" of the template
     * @param string $color own background color, '' for the one of the template
     * @return array property => value
     */
    public function button(string $color = ''): array
    {
        $style = $this->styleOf('#(?:^|\s)a?\.button$#i');
        if (!$style) {
            $style = array_merge($this->styleOf('#(?:^|\s)\.btn a$#i'), $this->styleOf('#(?:^|\s)\.btn-primary a$#i'));
        }
        if (preg_match('/^(#[0-9a-f]{3,8}|rgba?\([\d\s.,%]+\)|[a-z]+)(?=\s|$)/i', $style['background'] ?? '', $match)) {
            $style['background-color'] = $match[1];
        }
        $style = array_filter(array_intersect_key($style, array_flip(self::BUTTON_PROPERTIES)),
            fn(string $value): bool => (bool)preg_match('/^(?!.*(?:url|expression)\s*\()[#\w\s.,%()\'-]+$/i', $value));
        $style += array_diff_key(self::BUTTON, isset($style['background-color']) || isset($style['border']) ? ['background-color' => 1, 'color' => 1, 'border-radius' => 1] : []);
        if ($color !== '' && preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $color)) {
            unset($style['border'], $style['border-top'], $style['border-right'], $style['border-bottom'], $style['border-left'], $style['border-color']);
            $style['background-color'] = $color;
            $style['color'] = self::textColor($color);
        }
        return $style;
    }

    /**
     * White or dark text, whichever can be read better on a background
     * @param string $background hex color
     * @return string
     */
    public static function textColor(string $background): string
    {
        $luminance = 0.0;
        foreach (self::rgb($background) as $index => $value) {
            $value /= 255;
            $luminance += [0.2126, 0.7152, 0.0722][$index] * ($value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4);
        }
        return 1.05 / ($luminance + 0.05) >= ($luminance + 0.05) / 0.06 ? '#ffffff' : '#1a1a1a';
    }

    protected static function rgb(string $color): array
    {
        $hex = substr($color, 1);
        return array_map('hexdec', strlen($hex) < 6 ? array_map(fn(string $c): string => $c . $c, str_split(substr($hex, 0, 3))) : str_split(substr($hex, 0, 6), 2));
    }

    /**
     * HTML of the button. Outlook for Windows ignores padding and rounded corners of links: it gets a drawn button (VML),
     * all other programs a link.
     * @param string $url
     * @param string $text plain text
     * @param array $style see button()
     * @param int $maxWidth width of the text in the email
     * @return string
     */
    public static function renderButton(string $url, string $text, array $style, int $maxWidth = 560): string
    {
        $e = fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $css = 'display:inline-block;box-sizing:border-box;text-decoration:none';
        foreach ($style as $property => $value) {
            $css .= ';' . $property . ':' . $value;
        }

        $padding = self::lengths($style['padding'] ?? '');
        $size = self::length($style['font-size'] ?? '') ?: 16;
        $textWidth = (int)ceil(self::textWidth($text) * $size) + 4;
        $width = min($maxWidth, $textWidth + $padding[1] + $padding[3]);
        $lines = $width < $maxWidth ? 1 : (int)ceil($textWidth * 1.1 / max(1, $maxWidth - $padding[1] - $padding[3]));
        $height = (int)round($lines * $size * 1.5 + $padding[0] + $padding[2]);
        $radius = str_contains($style['border-radius'] ?? '', '%') ? $height : self::length($style['border-radius'] ?? '');
        $fill = $style['background-color'] ?? '';
        $hasFill = $fill !== '' && $fill !== 'transparent';
        preg_match('/#[0-9a-f]{3,8}\b/i', ($style['border'] ?? '') . ' ' . ($style['border-color'] ?? ''), $border);
        $pt = fn(float $px): string => round($px * 0.75, 1) . 'pt'; // points are scaled like the text on large screens
        $outlook = '<v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="' . $e($url) . '" style="height:' . $pt($height)
            . ';width:' . $pt($width) . ';v-text-anchor:middle" arcsize="' . min(50, (int)round(100 * $radius / $height)) . '%"'
            . ($border ? ' strokecolor="' . $border[0] . '"' : ' stroke="f"') . ($hasFill ? ' fillcolor="' . $e($fill) . '"' : ' filled="f"') . '><w:anchorlock/>'
            . '<center style="color:' . $e($style['color'] ?? '#000000') . ';font-family:' . $e($style['font-family'] ?? 'Arial, sans-serif') . ';font-size:' . $pt($size)
            . ';font-weight:' . $e($style['font-weight'] ?? 'normal') . (isset($style['text-transform']) ? ';text-transform:' . $e($style['text-transform']) : '') . '">' . $e($text) . '</center></v:roundrect>';
        return '<p style="margin:1.5em 0;mso-line-height-rule:at-least"><!--[if mso]>' . $outlook . '<![endif]--><!--[if !mso]><!--><a href="' . $e($url) . '" style="' . $e($css) . '">' . $e($text) . '</a><!--<![endif]--></p>';
    }

    /** Approximate width of a bold text in Arial, in em */
    protected static function textWidth(string $text): float
    {
        $width = 0.0;
        foreach (mb_str_split($text) as $char) {
            $width += match (true) {
                (bool)preg_match('/[ijl.,:;!|\'()\[\]ftI ]/u', $char) => 0.33,
                (bool)preg_match('/[mwMW@%]/u', $char) => 0.89,
                (bool)preg_match('/\p{Lu}/u', $char) => 0.72,
                mb_strwidth($char) > 1 => 1.0,
                default => 0.58,
            };
        }
        return $width;
    }

    // ------------------------------------------------------------------ width

    /**
     * Width that the template leaves for the text. Outlook for Windows does not know max-width: images must not be wider.
     * @return int pixels, 0 if it cannot be determined
     */
    public function contentWidth(): int
    {
        if (!class_exists(\DOMDocument::class) || !str_contains($this->html, '[[BODY]]')) {
            return 0;
        }
        $document = new \DOMDocument();
        $before = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $this->html);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $node = (new \DOMXPath($document))->query('//body//text()[contains(., "[[BODY]]")]')->item(0);
        $padding = 0;
        while (($node = $node?->parentNode) instanceof \DOMElement) {
            $style = $this->computed($node);
            $width = self::length($style['max-width'] ?? '') ?: self::length($style['width'] ?? '')
                ?: (preg_match('/^\d+$/D', $node->getAttribute('width')) ? (int)$node->getAttribute('width') : 0);
            $isRow = in_array($node->nodeName, ['tr', 'tbody', 'table'], true); // they have no padding
            $own = 0;
            if (!$isRow) {
                $lengths = self::lengths($style['padding'] ?? '');
                $own = (self::length($style['padding-left'] ?? '') ?: $lengths[3]) + (self::length($style['padding-right'] ?? '') ?: $lengths[1]);
            }
            if ($width >= 200) {
                $inside = $node->nodeName === 'td' && ($style['width'] ?? '') === '' || ($style['box-sizing'] ?? '') === 'border-box' ? $own : 0;
                return max(0, $width - $padding - $inside);
            }
            $padding += $own;
        }
        return 0;
    }

    /** Style of an element: rules of the style sheet whose last part matches, then its own style */
    protected function computed(\DOMElement $element): array
    {
        $style = [];
        $classes = preg_split('/\s+/', $element->getAttribute('class'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($this->rules as [$selector, $declarations]) {
            $parts = preg_split('/[\s>+~]+/', $selector) ?: [];
            if (!preg_match('/^([a-z][a-z0-9]*)?((?:[.#][\w-]+)*)$/i', (string)end($parts), $match) || (count($parts) > 1 && $match[2] === '')) {
                continue;
            }
            preg_match_all('/([.#])([\w-]+)/', $match[2], $names, PREG_SET_ORDER);
            $fits = $match[1] === '' || strtolower($match[1]) === $element->nodeName;
            foreach ($names as [, $type, $name]) {
                $fits = $fits && ($type === '#' ? $element->getAttribute('id') === $name : in_array($name, $classes, true));
            }
            if ($fits) {
                $style = array_merge($style, $declarations);
            }
        }
        return array_merge($style, self::declarations($element->getAttribute('style')));
    }

    // ------------------------------------------------------------------ CSS

    protected function styleOf(string $pattern): array
    {
        $style = [];
        foreach ($this->rules as [$selector, $declarations]) {
            if (preg_match($pattern, $selector)) {
                $style = array_merge($style, $declarations);
            }
        }
        return $style;
    }

    protected static function parseCss(string $html): array
    {
        $html = preg_replace('#<!--\[if.*?<!\[endif\]-->#is', '', $html) ?? ''; // only for Outlook
        preg_match_all('#<style\b[^>]*>(.*?)</style>#is', $html, $styles);
        $css = preg_replace(['#/\*.*?\*/#s', '#<!--|-->#', '#@[\w-]+[^{};]*(\{(?:[^{}]++|(?1))*\}|;)#'], '', implode("\n", $styles[1])) ?? '';
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $matches, PREG_SET_ORDER);
        $rules = [];
        foreach ($matches as [, $selectors, $declarations]) {
            foreach (explode(',', $selectors) as $selector) {
                $rules[] = [trim(preg_replace('/\s+/', ' ', $selector) ?? ''), self::declarations($declarations)];
            }
        }
        return $rules;
    }

    protected static function declarations(string $css): array
    {
        $result = [];
        foreach (explode(';', $css) as $declaration) {
            [$property, $value] = array_pad(explode(':', $declaration, 2), 2, '');
            if (trim($value) !== '') {
                $result[strtolower(trim($property))] = trim(str_ireplace('!important', '', $value));
            }
        }
        return $result;
    }

    protected static function length(string $value): int
    {
        return preg_match('/^(\d+(?:\.\d+)?)px\b/', trim($value), $match) ? (int)round((float)$match[1]) : 0;
    }

    /** @return int[] top, right, bottom, left */
    protected static function lengths(string $value): array
    {
        $values = array_map(self::length(...), preg_split('/\s+/', trim($value)) ?: []);
        return [$values[0] ?? 0, $values[1] ?? $values[0] ?? 0, $values[2] ?? $values[0] ?? 0, $values[3] ?? $values[1] ?? $values[0] ?? 0];
    }
}
