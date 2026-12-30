<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use FrontendNewsletter\OwnImages;
use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendNewsletter;
use ProcessWire\Page;

/**
 * Hidden pages with the uploaded images of a newsletter
 */
class OwnImagesTest extends TestCase
{
    private FrontendNewsletter $module;
    private Page $page;
    private bool $secure;

    protected function setUp(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        $this->module = $wire->modules->get('FrontendNewsletter');
        $this->secure = (bool)$wire->config->pagefileSecure;
        $this->page = $this->module->ownImages()->create($wire->pages->get('template=admin, name=frontend-newsletter, include=all'), 'fnl-test');
        $file = sys_get_temp_dir() . '/fnl-own.jpg';
        imagejpeg(imagecreatetruecolor(800, 400), $file);
        $this->page->of(false);
        $this->page->get(OwnImages::FIELD)->add($file);
        $this->page->save();
        unlink($file);
    }

    protected function tearDown(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        $wire->config->pagefileSecure = $this->secure;
        $this->module->ownImages()->delete((int)$this->page->id);
    }

    public function testFilesArePublicButNotThePage(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        $wire->config->pagefileSecure = true;
        $page = $wire->pages->getFresh($this->page->id);
        $this->assertTrue($page->isPublic());
        $this->assertFalse($page->secureFiles(), 'no protection, the subscribers have to load the files');
        $user = $wire->user;
        $wire->users->setCurrentUser($wire->users->getGuestUser());
        $this->assertFalse($page->viewable(), 'no page for visitors');
        $this->assertSame(0, $wire->pages->count('template=' . OwnImages::TEMPLATE), 'hidden');
        $this->assertSame([], $this->module->getPageImages($page), 'the selection is for editors only');
        $wire->users->setCurrentUser($user);
    }

    public function testImagesCanBeInserted(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        $user = $wire->user;
        $wire->users->setCurrentUser($wire->users->get('roles.name=superuser'));
        $groups = $this->module->getPageImages($this->page);
        $html = $this->module->renderPageImages($this->page, array_column($groups[0]['images'], 'id'), 'half', $wire->pages->get(1));
        $wire->users->setCurrentUser($user);
        $this->assertStringContainsString('<a href="' . $wire->pages->get(1)->httpUrl() . '"><img', $html);
        $this->assertStringContainsString('/files/' . $this->page->id . '/', $html);
    }

    public function testImagesAreDeletedWithTheNewsletter(): void
    {
        $id = $this->module->newsletters()->save(['list_ids' => [], 'subject' => 'fnl-test', 'body' => '']);
        $this->module->newsletters()->saveImagesPage($id, (int)$this->page->id);
        $directory = $this->page->filesPath();
        $this->assertDirectoryExists($directory);
        $this->module->ownImages()->deletePages(array_keys($this->module->newsletters()->imagesPages()), time() + 3 * 86400);
        $this->assertTrue($this->exists(), 'in use');
        $this->module->deleteNewsletter($id);
        $this->assertFalse($this->exists());
        clearstatcache();
        $this->assertFileDoesNotExist($directory . 'fnl-own.jpg');
    }

    public function testImagesOfUnsavedNewslettersAreDeletedAfterADay(): void
    {
        $used = array_keys($this->module->newsletters()->imagesPages());
        $this->module->ownImages()->deletePages($used);
        $this->assertTrue($this->exists());
        $this->module->ownImages()->deletePages($used, time() + 2 * 86400);
        $this->assertFalse($this->exists());
    }

    private function exists(): bool
    {
        return (bool)$GLOBALS['fnlTestWire']->database->query('SELECT COUNT(*) FROM `pages` WHERE `id` = ' . (int)$this->page->id)->fetchColumn();
    }
}
