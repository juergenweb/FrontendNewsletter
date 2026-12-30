<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use PHPUnit\Framework\TestCase;
use ProcessWire\Field;
use ProcessWire\Fieldgroup;
use ProcessWire\FrontendNewsletter;
use ProcessWire\Page;
use ProcessWire\Template;

/**
 * Images of a page for a newsletter. Field, template, page and files are created for the test and deleted afterwards.
 */
class PageImagesTest extends TestCase
{
    private static Field $field;
    private static Template $template;
    private static Page $page;
    private FrontendNewsletter $module;

    public static function setUpBeforeClass(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        self::$field = $wire->wire(new Field());
        self::$field->name = 'fnl_test_images';
        self::$field->type = $wire->modules->get('FieldtypeImage');
        self::$field->set('extensions', 'jpg png gif webp svg');
        self::$field->label = 'Photos';
        self::$field->save();
        $fieldgroup = $wire->wire(new Fieldgroup());
        $fieldgroup->name = 'fnl_test_images';
        $fieldgroup->add($wire->fields->get('title'));
        $fieldgroup->add(self::$field);
        $fieldgroup->save();
        self::$template = $wire->wire(new Template());
        self::$template->name = 'fnl_test_images';
        self::$template->fieldgroup = $fieldgroup;
        self::$template->filename = $wire->config->paths->templates . 'home.php';
        self::$template->save();
        self::$page = $wire->pages->add('fnl_test_images', 1, 'fnl-test-images', ['title' => 'Images']);
        self::$page->of(false);
        foreach (self::files() as $file) {
            self::$page->fnl_test_images->add($file);
            unlink($file);
        }
        self::$page->fnl_test_images->first()->description = 'Soup & "bread"';
        self::$page->save();
    }

    /** @return string[] paths of new test images */
    private static function files(): array
    {
        $directory = sys_get_temp_dir() . '/fnltest';
        is_dir($directory) || mkdir($directory);
        $image = imagecreatetruecolor(1600, 800);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 80, 40));
        imagejpeg($image, "$directory/big.jpg");
        imagewebp($image, "$directory/web.webp");
        $small = imagecreatetruecolor(100, 100);
        imagepng($small, "$directory/small.png");
        imagesavealpha($image, true);
        imagealphablending($image, false);
        imagefilledrectangle($image, 0, 0, 800, 800, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagewebp($image, "$directory/logo.webp");
        file_put_contents("$directory/icon.svg", '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>');
        return ["$directory/big.jpg", "$directory/small.png", "$directory/web.webp", "$directory/logo.webp", "$directory/icon.svg"];
    }

    public static function tearDownAfterClass(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        $wire->pages->delete(self::$page);
        $fieldgroup = self::$template->fieldgroup;
        $wire->templates->delete(self::$template);
        $wire->fieldgroups->delete($fieldgroup);
        $wire->fields->delete(self::$field);
    }

    protected function setUp(): void
    {
        $this->module = $GLOBALS['fnlTestWire']->modules->get('FrontendNewsletter');
    }

    private function html(array $names, string $size = 'full', ?Page $link = null): string
    {
        return $this->module->renderPageImages(self::$page, array_map(fn(string $name): string => 'fnl_test_images:' . $name, $names), $size, $link);
    }

    /** Files of the page for the images in the HTML */
    private function sizes(string $html): array
    {
        preg_match_all('/src="([^"]+)"/', $html, $matches);
        return array_map(fn(string $url): array => array_slice(getimagesize(self::$page->filesPath() . basename($url)), 0, 3), $matches[1]);
    }

    public function testImagesWithoutSvg(): void
    {
        $groups = $this->module->getPageImages(self::$page);
        $this->assertSame('Photos', $groups[0]['label']);
        $this->assertSame(['fnl_test_images:big.jpg', 'fnl_test_images:small.png', 'fnl_test_images:web.webp', 'fnl_test_images:logo.webp'], array_column($groups[0]['images'], 'id'));
        $this->assertSame('Soup & "bread"', $groups[0]['images'][0]['alt']);
    }

    public function testSmallerCopyWithDescription(): void
    {
        $html = $this->html(['big.jpg']);
        $this->assertMatchesRegularExpression('#^<p><img src="https?://[^"]+\.jpg" alt="Soup &amp; &quot;bread&quot;" width="560"></p>$#', $html);
        $this->assertSame([[1120, 560, IMAGETYPE_JPEG]], $this->sizes($html));
        $this->assertSame([[500, 250, IMAGETYPE_JPEG]], $this->sizes($this->html(['big.jpg'], 'half')));
        $this->assertSame(1600, self::$page->fnl_test_images->first()->width(), 'the original stays');
    }

    public function testSmallImagesAreNotEnlarged(): void
    {
        $this->assertStringContainsString('width="100"', $this->html(['small.png']));
        $this->assertSame([[100, 100, IMAGETYPE_PNG]], $this->sizes($this->html(['small.png'])));
    }

    public function testWebpBecomesJpgOrPng(): void
    {
        $this->assertSame([[300, 150, IMAGETYPE_JPEG], [300, 150, IMAGETYPE_PNG]], $this->sizes($this->html(['web.webp', 'logo.webp'], 'small')));
    }

    public function testSmallerImagesStandSideBySide(): void
    {
        $this->assertSame(1, substr_count($this->html(['big.jpg', 'small.png'], 'half'), '<p>'));
        $this->assertSame(2, substr_count($this->html(['big.jpg', 'small.png']), '<p>'));
    }

    public function testLinkToThePage(): void
    {
        $this->assertStringContainsString('<a href="' . self::$page->httpUrl() . '"><img', $this->html(['big.jpg'], 'full', self::$page));
        self::$page->addStatus(Page::statusUnpublished);
        $this->assertStringNotContainsString('<a ', $this->html(['big.jpg'], 'full', self::$page));
        self::$page->removeStatus(Page::statusUnpublished);
    }

    public function testUnknownImages(): void
    {
        $this->assertSame('', $this->html(['icon.svg', '../../config.php']));
        $page = $GLOBALS['fnlTestWire']->pages->getFresh(self::$page->id);
        $page->of(false);
        $page->fnl_test_images->removeAll(); // not saved
        $this->assertSame([], $this->module->getPageImages($page));
    }
}
