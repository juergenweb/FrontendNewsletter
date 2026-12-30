<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use PHPUnit\Framework\TestCase;
use ProcessWire\Field;
use ProcessWire\Fieldgroup;
use ProcessWire\FrontendNewsletter;
use ProcessWire\Page;
use ProcessWire\Template;

/** Texts and images in the items of repeaters. Skipped if the core modules for repeaters are not installed. */
class RepeaterTest extends TestCase
{
    private const FIELDS = ['fnl_rep_line' => ['FieldtypeText', 'Line'], 'fnl_rep_secret' => ['FieldtypeText', 'Secret'], 'fnl_rep_photo' => ['FieldtypeImage', 'Photo'],
        'fnl_rep_inner' => ['FieldtypeRepeater', 'Inner'], 'fnl_rep_blocks' => ['FieldtypeRepeater', 'Blocks'], 'fnl_rep_box' => ['FieldtypeFieldsetPage', 'Box']];
    private const REPEATERS = ['fnl_rep_inner' => ['fnl_rep_line'], 'fnl_rep_blocks' => ['title', 'fnl_rep_line', 'fnl_rep_secret', 'fnl_rep_photo', 'fnl_rep_inner'], 'fnl_rep_box' => ['fnl_rep_line']];

    private static ?Template $template = null;
    private static ?Page $page = null;
    private FrontendNewsletter $module;

    public static function setUpBeforeClass(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        if (!$wire->modules->isInstalled('FieldtypeRepeater') || !$wire->modules->isInstalled('FieldtypeFieldsetPage')) {
            return;
        }
        foreach (self::FIELDS as $name => [$type, $label]) {
            $field = $wire->wire(new Field());
            $field->name = $name;
            $field->type = $wire->modules->get($type);
            $field->label = $label;
            if ($type === 'FieldtypeImage') {
                $field->set('extensions', 'jpg png gif webp');
            }
            if ($name === 'fnl_rep_secret') {
                $field->set('useRoles', true);
            }
            $field->save();
            if (isset(self::REPEATERS[$name])) {
                $template = $field->type->_getRepeaterTemplate($field);
                foreach (self::REPEATERS[$name] as $child) {
                    $template->fieldgroup->add($wire->fields->get($child));
                }
                $template->fieldgroup->save();
                $field->set('repeaterFields', array_map(fn(string $child): int => $wire->fields->get($child)->id, self::REPEATERS[$name]));
                $field->save();
            }
        }
        $fieldgroup = $wire->wire(new Fieldgroup());
        $fieldgroup->name = 'fnl_test_repeater';
        foreach (['title', 'fnl_rep_box', 'fnl_rep_blocks', 'fnl_rep_line', 'fnl_rep_photo'] as $name) {
            $fieldgroup->add($wire->fields->get($name));
        }
        $fieldgroup->save();
        self::$template = $wire->wire(new Template());
        self::$template->name = 'fnl_test_repeater';
        self::$template->fieldgroup = $fieldgroup;
        self::$template->filename = $wire->config->paths->templates . 'home.php';
        self::$template->save();
        self::$page = $page = $wire->pages->add('fnl_test_repeater', 1, 'fnl-test-repeater', ['title' => 'Repeater', 'fnl_rep_line' => 'Below']);
        $page->of(false);
        $page->fnl_rep_box->fnl_rep_line = 'In the box';
        $page->save('fnl_rep_box');
        self::addImage($page);
        foreach (['One', 'Off', 'Two'] as $text) {
            $item = $page->fnl_rep_blocks->getNew();
            $item->save();
            $item->title = "Title $text";
            $item->fnl_rep_line = "$text <b>";
            $item->fnl_rep_secret = 'Secret';
            self::addImage($item);
            if ($text === 'Two') {
                $inner = $item->fnl_rep_inner->getNew();
                $inner->fnl_rep_line = 'Nested';
                $inner->save();
                $item->fnl_rep_inner->add($inner);
            }
            if ($text === 'Off') {
                $item->addStatus(Page::statusUnpublished);
            }
            $item->save();
            $page->fnl_rep_blocks->add($item);
        }
        $page->save();
    }

    private static function addImage(Page $page): void
    {
        $file = sys_get_temp_dir() . '/fnl-rep.jpg';
        imagejpeg(imagecreatetruecolor(800, 400), $file);
        $page->fnl_rep_photo->add($file);
        $page->save();
        unlink($file);
    }

    public static function tearDownAfterClass(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        if (self::$page) {
            $wire->pages->delete($wire->pages->getFresh(self::$page->id), true);
        }
        if (self::$template) {
            $fieldgroup = self::$template->fieldgroup;
            $wire->templates->delete(self::$template);
            $wire->fieldgroups->delete($fieldgroup);
            foreach (['fnl_rep_box', 'fnl_rep_blocks', 'fnl_rep_inner', 'fnl_rep_photo', 'fnl_rep_secret', 'fnl_rep_line'] as $name) {
                $wire->fields->delete($wire->fields->get($name));
            }
        }
    }

    protected function setUp(): void
    {
        if (!self::$page) {
            $this->markTestSkipped('Needs the core modules FieldtypeRepeater and FieldtypeFieldsetPage.');
        }
        $this->module = $GLOBALS['fnlTestWire']->modules->get('FrontendNewsletter');
    }

    private function page(): Page
    {
        return $GLOBALS['fnlTestWire']->pages->getFresh(self::$page->id);
    }

    public function testTextsOfPublishedItemsInTheOrderOfThePage(): void
    {
        $texts = array_column($this->module->getPageTexts($this->page())['texts'], 'preview', 'label');
        $this->assertSame(['Box: Line' => 'In the box', 'Blocks 1: Title' => 'Title One', 'Blocks 1: Line' => 'One <b>', 'Blocks 2: Title' => 'Title Two', 'Blocks 2: Line' => 'Two <b>',
            'Blocks 2: Inner 1: Line' => 'Nested', 'Line' => 'Below'], $texts);
    }

    public function testImagesOfARepeaterAreOneGroup(): void
    {
        $groups = $this->module->getPageImages($this->page());
        $this->assertSame(['Blocks: Photo' => 2, 'Photo' => 1], array_map('count', array_column($groups, 'images', 'label')));
        $ids = array_column($groups[0]['images'], 'id');
        $this->assertCount(2, array_unique($ids), 'the same file name in two items');
        $html = $this->module->renderPageImages($this->page(), [$ids[1]], 'half');
        $this->assertSame(1, substr_count($html, '<img'));
        $item = $this->page()->getUnformatted('fnl_rep_blocks')->last();
        $this->assertStringContainsString('/' . $item->id . '/', $html);
    }

    public function testNothingOfItemsOfAPageThatTheUserMayNotSee(): void
    {
        $page = $this->page();
        $page->of(false);
        $page->addStatus(Page::statusUnpublished);
        $page->save();
        try {
            $item = $this->page()->getUnformatted('fnl_rep_blocks')->first();
            $this->assertSame([], $this->module->getPageImages($this->page()));
            $this->assertSame([], $this->module->getPageTexts($item)['texts']);
        } finally {
            $page->removeStatus(Page::statusUnpublished);
            $page->save();
        }
    }
}
