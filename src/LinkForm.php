<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * The button on the page of a link in an email: confirm or end the subscription (FrontendForms).
 * The link itself changes nothing, because email scanners open links: only the button does.
 *
 * File name: LinkForm.php
 */

use FrontendForms\Button;
use FrontendForms\Form;
use FrontendForms\InputCheckboxMultiple;

class LinkForm extends Form
{
    /** @var callable */
    protected $callback;
    protected string $doneMessage;
    protected bool $done = false; // the button was clicked during this request

    /**
     * @param string $id id of the form
     * @param string $action URL the form is sent to (the link, so the token is sent again)
     * @param string $label text of the button
     * @param string $success message after the button (plain text)
     * @param string $done message if there was nothing left to do (plain text)
     * @param callable $callback does the work with the chosen options, returns false if there was nothing left to do
     * @param array $options checkboxes of which at least one has to be chosen: value => label (plain text)
     * @param array $checked values that are preselected
     * @throws \Exception
     */
    public function __construct(string $id, string $action, string $label, string $success, string $done, callable $callback, array $options = [], array $checked = [])
    {
        $this->callback = $callback;
        $this->doneMessage = $done;
        parent::__construct($id);
        $this->setAttribute('action', $action);
        $this->disableCaptcha(); // the token of the link is the proof
        $this->setMinTime(0); // one button: a fast click is no sign of a bot

        if ($options) {
            $field = new InputCheckboxMultiple('lists');
            $field->setLabel($this->_('Newsletters'));
            $field->alignVertical();
            foreach ($options as $value => $text) {
                $field->addOption(htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8'), (string)$value);
            }
            $field->setDefaultValue(array_map('strval', $checked));
            $field->setRule('required')->setCustomMessage($this->_('Please choose at least one newsletter.'));
            $field->setRule('subset', array_map('strval', array_keys($options)));
            $this->add($field);
        }

        $button = new Button('submit');
        $button->setAttribute('value', $label);
        $this->add($button);
        $this->setSuccessMsg($success);
    }

    /**
     * @return string
     * @throws \Exception
     */
    public function render(): string
    {
        if ($this->isValid()) {
            $this->done = true;
            if (!($this->callback)(array_map('intval', (array)($this->getValue('lists') ?? [])))) {
                $this->setSuccessMsg($this->doneMessage);
                $this->alert->setText($this->getSuccessMsg()); // the alert got its text in isValid()
            }
        }
        return parent::render();
    }

    /**
     * Was the button clicked during this request?
     * @return bool
     */
    public function isDone(): bool
    {
        return $this->done;
    }
}
