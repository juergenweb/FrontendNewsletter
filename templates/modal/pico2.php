<?php

declare(strict_types=1);

/*
 * Dialog with the privacy notice: Pico CSS 2 (native HTML element dialog with article, styles of Pico)
 * Chosen by the CSS framework set in FrontendForms (file name = name of the framework file without .json).
 *
 * Variables (already escaped): $id, $title, $close (label of the close button), $body (HTML of the notice)
 * The root element needs the id and data-fnl-modal (dialog, uikit, bootstrap or bulma) for the script of the module.
 */

namespace ProcessWire;

/** @var string $id */
/** @var string $title */
/** @var string $close */
/** @var string $body */
?>
<dialog class="fnl-privacy-dialog" id="<?= $id ?>" data-fnl-modal="dialog" aria-labelledby="<?= $id ?>-title">
    <article>
        <header>
            <button type="button" rel="prev" data-fnl-privacy-close aria-label="<?= $close ?>"></button>
            <p><strong id="<?= $id ?>-title"><?= $title ?></strong></p>
        </header>
        <?= $body ?>
    </article>
</dialog>
