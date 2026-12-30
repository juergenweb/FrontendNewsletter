<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * Uploaded images of the newsletters. Every newsletter with own images has a hidden page below Setup > Newsletter: the
 * files get the usual public address /site/assets/files/{id}/, and the page editor can crop and describe them.
 *
 * File name: OwnImages.php
 */

use ProcessWire\Field;
use ProcessWire\Fieldgroup;
use ProcessWire\Page;
use ProcessWire\Pageimage;
use ProcessWire\Template;
use ProcessWire\Wire;
use ProcessWire\WireInputData;

class OwnImages extends Wire
{
    public const TEMPLATE = 'frontend-newsletter-images';
    public const FIELD = 'frontend_newsletter_images';
    public const EXTENSIONS = 'jpg jpeg png gif'; // the image functions of ProcessWire cannot read WebP with GD
    public const UPLOAD_EXTENSIONS = self::EXTENSIONS . ' webp'; // WebP is converted, see upload()
    public const MAX_SIZE = 1600; // larger photos are reduced when they are uploaded
    public const UNUSED_SECONDS = 86400; // images of a newsletter that was never saved

    /**
     * Create the field and the template if they are missing
     * @param string $label label of the field and the template
     */
    public function install(string $label): void
    {
        $wire = $this->wire();
        $field = $wire->fields->get(self::FIELD);
        if (!$field) {
            $field = $wire->wire(new Field());
            $field->name = self::FIELD;
            $field->type = $wire->modules->get('FieldtypeImage');
            $field->label = $label;
            $field->icon = 'picture-o';
            $field->set('extensions', self::EXTENSIONS);
            $field->set('maxFiles', 0);
            $field->set('maxWidth', self::MAX_SIZE);
            $field->set('maxHeight', self::MAX_SIZE);
            $field->set('descriptionRows', 1);
            $field->save();
        }
        if ($wire->templates->get(self::TEMPLATE)) {
            return;
        }
        $fieldgroup = $wire->fieldgroups->get(self::TEMPLATE);
        if (!$fieldgroup) {
            $fieldgroup = $wire->wire(new Fieldgroup());
            $fieldgroup->name = self::TEMPLATE;
            $fieldgroup->add($wire->fields->get('title'));
            $fieldgroup->add($field);
            $fieldgroup->save();
        }
        $template = $wire->wire(new Template());
        $template->name = self::TEMPLATE;
        $template->label = $label;
        $template->fieldgroup = $fieldgroup;
        $template->noChildren = 1;
        $template->noParents = 1; // only this class creates pages
        // Guests may "view" the pages: the files are public then, also with $config->pagefileSecure. There is no
        // template file, so the pages themselves cannot be opened.
        $template->useRoles = 1;
        $template->setRoles([$wire->roles->getGuestRole()->id], 'view');
        $template->save();
    }

    /** Delete all pages with their images, the template and the field */
    public function uninstall(): void
    {
        $wire = $this->wire();
        $this->deletePages();
        $template = $wire->templates->get(self::TEMPLATE);
        if ($template) {
            $wire->templates->delete($template);
        }
        $fieldgroup = $wire->fieldgroups->get(self::TEMPLATE);
        if ($fieldgroup) {
            $wire->fieldgroups->delete($fieldgroup);
        }
        $field = $wire->fields->get(self::FIELD);
        if ($field) {
            $wire->fields->delete($field);
        }
    }

    public function isOwn(Page $page): bool
    {
        return $page->id && $page->template && $page->template->name === self::TEMPLATE;
    }

    public function find(int $id): ?Page
    {
        $page = $id ? $this->wire()->pages->get($id) : null;
        return $page && $this->isOwn($page) ? $page : null;
    }

    /**
     * New hidden page
     * @param Page $parent
     * @param string $title
     * @return Page
     */
    public function create(Page $parent, string $title): Page
    {
        $page = $this->wire()->wire(new Page());
        $page->template = $this->wire()->templates->get(self::TEMPLATE);
        $page->parent = $parent;
        $page->name = 'images-' . bin2hex(random_bytes(6)); // the files are public, but nobody should guess the pages
        $page->title = $title;
        $page->addStatus(Page::statusHidden);
        $page->save();
        return $page;
    }

    /**
     * Add the uploaded files of $_FILES[FIELD]. The image field of ProcessWire checks and reduces them.
     * @param Page $page
     * @return string[] errors
     */
    public function upload(Page $page): array
    {
        $page->of(false);
        $images = $page->get(self::FIELD);
        $inputfield = $page->getInputfield(self::FIELD);
        $inputfield->set('extensions', self::UPLOAD_EXTENSIONS);
        $inputfield->set('noAjax', 1); // a normal upload, without temporary files
        $errors = [];
        try {
            $inputfield->processInput($this->wire()->wire(new WireInputData()));
            $errors = array_map('strval', array_merge($inputfield->getErrors(true), $inputfield->getWireUpload()->getErrors(true)));
        } catch (\Throwable $e) {
            $errors[] = $e->getMessage();
        }
        foreach ($images->getArray() as $image) {
            // the extension is not enough: a file with other content is not an image
            if ($image instanceof Pageimage && !@getimagesize($image->filename())) {
                $errors[] = $image->basename();
                $images->delete($image);
            } elseif ($image instanceof Pageimage && $image->ext() === 'webp') {
                $errors = array_merge($errors, $this->replaceWebp($page, $image) ? [] : [$image->basename()]);
            }
        }
        $page->save(self::FIELD);
        return array_values($errors);
    }

    /** Replace a WebP image by a JPG or PNG file */
    protected function replaceWebp(Page $page, Pageimage $image): bool
    {
        $directory = $this->wire()->files->tempDir('fnl')->get();
        $name = EmailImage::convert($image->filename(), $directory . $image->basename(false), self::MAX_SIZE);
        if ($name !== '') {
            $page->get(self::FIELD)->add($directory . $name); // chooses another name if there is already such a file
        }
        $page->get(self::FIELD)->delete($image);
        return $name !== '';
    }

    public function delete(int $id): void
    {
        $page = $this->find($id);
        if ($page) {
            $this->wire()->pages->delete($page, true);
        }
    }

    /**
     * Delete all pages, or only the ones of newsletters that were never saved
     * @param int[]|null $usedIds null: all
     * @param int|null $now
     * @return int
     */
    public function deletePages(?array $usedIds = null, ?int $now = null): int
    {
        if (!$this->wire()->templates->get(self::TEMPLATE)) {
            return 0;
        }
        $count = 0;
        foreach ($this->wire()->pages->find('template=' . self::TEMPLATE . ', include=all') as $page) {
            if ($usedIds === null || (!in_array((int)$page->id, $usedIds, true) && (int)$page->created < ($now ?? time()) - self::UNUSED_SECONDS)) {
                $this->wire()->pages->delete($page, true);
                $count++;
            }
        }
        return $count;
    }
}
