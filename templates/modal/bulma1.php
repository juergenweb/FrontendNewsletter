<?php

declare(strict_types=1);

/*
 * Dialog with the privacy notice: Bulma 1 (component Modal, opened and closed by the script of the module)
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
<div class="modal fnl-privacy-dialog" id="<?= $id ?>" data-fnl-modal="bulma" role="dialog" aria-modal="true" aria-labelledby="<?= $id ?>-title">
    <div class="modal-background" data-fnl-privacy-close></div>
    <div class="modal-card">
        <header class="modal-card-head">
            <p class="modal-card-title" id="<?= $id ?>-title"><?= $title ?></p>
            <button type="button" class="delete" data-fnl-privacy-close aria-label="<?= $close ?>"></button>
        </header>
        <section class="modal-card-body content"><?= $body ?></section>
    </div>
</div>
