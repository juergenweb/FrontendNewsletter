<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * Smaller copies of WebP images as JPG or PNG: some email programs do not show WebP, and the image functions of
 * ProcessWire keep the format
 *
 * File name: EmailImage.php
 */

class EmailImage
{
    public const FORMATS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    /** Displayed width in pixels. The files are twice as wide for sharp images on phones. */
    public const SIZES = ['full' => 560, 'half' => 250, 'small' => 150];

    public const QUALITY = 82;

    /** Largest height of an image in full width: a photo in portrait format would fill the whole screen */
    public const MAX_HEIGHT = 560;

    /**
     * Width in which an image is shown in the newsletter
     * @param string $size key of SIZES
     * @param int $width of the original, 0: unknown
     * @param int $height
     * @return int
     */
    public static function displayWidth(string $size, int $width, int $height): int
    {
        $limit = self::SIZES[$size] ?? self::SIZES['full'];
        if ($width < 1 || $height < 1) {
            return $limit;
        }
        if ($limit === self::SIZES['full']) {
            $limit = min($limit, max(1, (int)round(self::MAX_HEIGHT * $width / $height)));
        }
        return min($limit, $width);
    }

    /** Width of the copies of WebP images that can be edited */
    public const EDIT_WIDTH = 2400;

    /**
     * The image that has to be opened to edit a copy of a newsletter
     * @param string $file file name, e.g. photo.1120x0-fnl.jpg, photo.1120x0-fnl-webp.jpg or, already edited,
     *                     photo-fnl-webp.400x0-is.jpg
     * @return array [original, e.g. photo.jpg or photo.webp, is $file a copy that is opened itself?]. ['', false] if it is no such copy
     */
    public static function original(string $file): array
    {
        if (preg_match('#^([^/\\\\]+)-fnl-webp(?:\.[^/\\\\]+)?\.(?:jpg|png)$#Di', $file, $match) && !preg_match('#\.\d+x0$#', $match[1])) {
            return [$match[1] . '.webp', true];
        }
        return preg_match('#^([^/\\\\]+)\.\d+x0-fnl(-webp)?\.([a-z]+)$#Di', $file, $match) ? [$match[1] . '.' . ($match[2] !== '' ? 'webp' : $match[3]), false] : ['', false];
    }

    /**
     * @param string $source path of the WebP file
     * @param string $target path of the copy without extension
     * @param int $width
     * @return string file name of the copy, '' if the image cannot be read
     */
    public static function convert(string $source, string $target, int $width): string
    {
        foreach (['jpg', 'png'] as $extension) {
            if (is_file($target . '.' . $extension) && filemtime($target . '.' . $extension) >= filemtime($source)) {
                return basename($target) . '.' . $extension;
            }
        }
        $image = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($source) : false;
        if (!$image) {
            return '';
        }
        $transparent = self::isTransparent($image);
        $width = min($width, imagesx($image));
        $height = max(1, (int)round(imagesy($image) * $width / imagesx($image)));
        $copy = imagecreatetruecolor($width, $height);
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
        $target .= $transparent ? '.png' : '.jpg';
        $ok = $transparent ? imagepng($copy, $target, 9) : imagejpeg($copy, $target, self::QUALITY);
        return $ok ? basename($target) : '';
    }

    /**
     * Has an image transparent pixels? Checks a small copy, that is enough for logos and cut-out images.
     */
    protected static function isTransparent(\GdImage $image): bool
    {
        $size = 60;
        $small = imagecreatetruecolor($size, $size);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $image, 0, 0, 0, 0, $size, $size, imagesx($image), imagesy($image));
        for ($x = 0; $x < $size; $x++) {
            for ($y = 0; $y < $size; $y++) {
                if (((imagecolorat($small, $x, $y) >> 24) & 0x7F) > 5) {
                    return true;
                }
            }
        }
        return false;
    }
}
