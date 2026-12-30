<?php

declare(strict_types=1);

/*
 * Dialog with the privacy notice: without CSS framework (native HTML element dialog, styles of the module)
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
    <div class="fnl-privacy-dialog-head">
        <strong class="fnl-privacy-dialog-title" id="<?= $id ?>-title"><?= $title ?></strong>
        <button type="button" class="fnl-privacy-dialog-close" data-fnl-privacy-close aria-label="<?= $close ?>">&times;</button>
    </div>
    <div class="fnl-privacy-dialog-body"><?= $body ?></div>
</dialog>
