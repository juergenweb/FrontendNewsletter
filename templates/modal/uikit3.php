<?php

declare(strict_types=1);

/*
 * Dialog with the privacy notice: UIkit 3 (component Modal)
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
<div class="fnl-privacy-dialog" id="<?= $id ?>" data-fnl-modal="uikit" uk-modal aria-labelledby="<?= $id ?>-title">
    <div class="uk-modal-dialog">
        <button class="uk-modal-close-default" type="button" uk-close aria-label="<?= $close ?>"></button>
        <div class="uk-modal-header">
            <h2 class="uk-modal-title" id="<?= $id ?>-title"><?= $title ?></h2>
        </div>
        <div class="uk-modal-body" uk-overflow-auto><?= $body ?></div>
    </div>
</div>
