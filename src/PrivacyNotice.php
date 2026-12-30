<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * The modal window with the privacy notice of the newsletter: template of the CSS framework set in FrontendForms
 * (templates/modal/{framework}.php, own copy in site/templates/FrontendNewsletter/modal/), styles and script.
 *
 * File name: PrivacyNotice.php
 */

class PrivacyNotice
{
    public const DIALOG_ID = 'fnl-privacy-dialog';

    /**
     * Template for a framework, unknown frameworks: none.php
     * @param string $framework file set in FrontendForms (e.g. uikit3.json)
     * @param string $ownPath folder with own copies
     * @return string path of the file
     */
    public static function template(string $framework, string $ownPath): string
    {
        $name = preg_replace('/[^a-z0-9_-]/i', '', basename($framework, '.json')) ?: 'none';
        $module = dirname(__DIR__) . '/templates/modal/';
        foreach ([$ownPath . $name, $module . $name, $ownPath . 'none'] as $file) {
            if (is_file($file . '.php')) {
                return $file . '.php';
            }
        }
        return $module . 'none.php';
    }

    /**
     * The dialog with its script. Own styles only without framework, the frameworks style their modal themselves.
     * @param string $template path of the template
     * @param string $title escaped
     * @param string $close escaped label of the close button
     * @param string $body HTML of the notice
     * @return string
     */
    public static function render(string $template, string $title, string $close, string $body): string
    {
        $render = static function (string $__file, string $id, string $title, string $close, string $body): string {
            ob_start();
            include $__file;
            return trim((string)ob_get_clean());
        };
        return $render($template, self::DIALOG_ID, $title, $close, $body)
            . (basename($template) === 'none.php' ? '<style>' . self::styles() . '</style>' : '')
            . '<script>' . self::script() . '</script>';
    }

    /**
     * Low specificity with :where(), so that the CSS of the site wins
     * @return string
     */
    protected static function styles(): string
    {
        return ':where(.fnl-privacy-dialog){width:min(760px,calc(100% - 2rem));color:inherit;max-height:85vh;padding:0;border:0;border-radius:8px;box-shadow:0 10px 40px rgba(0,0,0,.25)}'
            . ':where(.fnl-privacy-dialog)::backdrop{background:rgba(0,0,0,.5)}'
            . ':where(.fnl-privacy-dialog-head){display:flex;justify-content:space-between;align-items:center;gap:1rem;padding:1rem 1.5rem;border-bottom:1px solid rgba(0,0,0,.1);position:sticky;top:0;background:inherit}'
            . ':where(.fnl-privacy-dialog-close){border:0;background:none;font-size:1.75rem;line-height:1;cursor:pointer;padding:0 .25rem}'
            . ':where(.fnl-privacy-dialog-body){padding:1rem 1.5rem 1.5rem}';
    }

    /**
     * The link opens the dialog. Without JavaScript (or without the script of the framework) it opens the notice
     * with the GET parameter instead.
     * @return string
     */
    protected static function script(): string
    {
        return <<<'JS'
(function () {
    function closeBulma(modal) {
        modal.classList.remove('is-active');
        document.documentElement.classList.remove('is-clipped');
    }
    function open(modal) {
        var type = modal.getAttribute('data-fnl-modal');
        if (type === 'uikit' && window.UIkit) {
            window.UIkit.modal(modal).show();
        } else if (type === 'bootstrap' && window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modal).show();
        } else if (type === 'bulma') {
            modal.classList.add('is-active');
            document.documentElement.classList.add('is-clipped');
        } else if (type === 'dialog' && typeof modal.showModal === 'function') {
            modal.showModal();
        } else {
            return false; // the link opens the notice with the GET parameter
        }
        return true;
    }
    document.addEventListener('click', function (e) {
        if (!e.target.closest) {
            return;
        }
        var link = e.target.closest('a[data-fnl-privacy]');
        if (link) {
            var modal = document.getElementById(link.getAttribute('data-fnl-privacy'));
            if (modal && open(modal)) {
                e.preventDefault();
            }
            return;
        }
        var close = e.target.closest('[data-fnl-privacy-close]');
        var modal = close ? close.closest('[data-fnl-modal]') : null;
        if (modal && modal.getAttribute('data-fnl-modal') === 'bulma') {
            closeBulma(modal);
        } else if (modal && typeof modal.close === 'function') {
            modal.close();
        } else if (e.target.tagName === 'DIALOG' && e.target.hasAttribute('data-fnl-modal')) {
            e.target.close(); // click on the backdrop
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('[data-fnl-modal="bulma"].is-active').forEach(closeBulma);
        }
    });
})();
JS;
    }
}
