<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * Form behind the personal link "Change your data" (FrontendForms): subscribers change their name, salutation, language
 * and lists. The email address cannot be changed: a new one needs a registration with double opt-in.
 *
 * File name: EditForm.php
 */

use FrontendForms\Button;
use FrontendForms\Form;
use FrontendForms\Select;
use ProcessWire\FrontendNewsletter;

class EditForm extends SubscribeForm
{
    protected array $subscriber;
    /** @var string[] */
    protected array $changeable = [];
    protected bool $done = false; // the data was saved during this request

    /**
     * @param FrontendNewsletter $module
     * @param array $subscriber subscriber_id, firstname, lastname, gender, language_id
     * @param int[] $listIds lists that can be chosen
     * @param int[] $activeListIds lists with an active subscription
     * @param string $action the personal link, so that the token is sent again
     * @throws \Exception
     */
    public function __construct(FrontendNewsletter $module, array $subscriber, array $listIds, array $activeListIds, string $action)
    {
        $this->module = $module;
        $this->subscriber = $subscriber;
        $this->listIds = $listIds;
        Form::__construct('fnl-edit'); // not the fields of the registration form
        $this->setAttribute('action', $action);
        $this->disableCaptcha(); // the token of the link is the proof
        $this->setMinTime(0); // the form is already filled in

        // stored data is always shown, also if the registration form does not ask for it any more
        if ((string)$module->get('askGender') !== '' || $subscriber['gender'] !== '') {
            $this->addGender($subscriber['gender'] !== '' ? $subscriber['gender'] : Rules::NOT_SPECIFIED);
            $this->changeable[] = $module->getGenderLabel() ?? $this->_('Salutation');
        }
        if ((string)$module->get('nameFields') !== '' || $subscriber['firstname'] . $subscriber['lastname'] !== '') {
            $this->addNames($subscriber);
            array_push($this->changeable, $this->_('First name'), $this->_('Last name'));
        }
        $languages = $module->getLanguageTitles();
        if (count($languages) > 1) {
            $language = new Select('language');
            $language->setLabel($this->_('Language of the newsletter'));
            foreach ($languages as $id => $title) {
                $language->addOption(htmlspecialchars($title, ENT_QUOTES, 'UTF-8'), (string)$id);
            }
            $language->setRule('required');
            $language->setRule('in', array_map('strval', array_keys($languages)), true);
            $language->setDefaultValue((string)(isset($languages[$subscriber['language_id']]) ? $subscriber['language_id'] : array_key_first($languages)));
            $this->add($language);
            $this->changeable[] = $this->_('Language of the newsletter');
        }
        if (count($listIds) > 1) {
            $this->addLists($activeListIds);
            $this->changeable[] = $this->_('Newsletters');
        }

        $button = new Button('submit');
        $button->setAttribute('value', $this->_('Save'));
        $this->add($button);
        $this->setSuccessMsg($this->_('Your changes have been saved.'));
    }

    /**
     * Labels of the fields in the form, for the note above it
     * @return string[] plain text, empty if there is nothing to change: one list, one language and no names
     */
    public function getChangeable(): array
    {
        return $this->changeable;
    }

    /**
     * Validate, save and render the form or the message
     * @return string
     * @throws \Exception
     */
    public function render(): string
    {
        if ($this->isValid()) {
            $this->done = true;
            $data = [];
            foreach (['gender' => 'gender', 'firstname' => 'firstname', 'lastname' => 'lastname', 'language' => 'language_id'] as $field => $name) {
                if ($this->getValue($field) !== null) { // only fields of the form
                    $data[$name] = (string)$this->getValue($field);
                }
            }
            $lists = count($this->listIds) > 1 ? array_values(array_intersect($this->listIds, array_map('intval', (array)($this->getValue('lists') ?? [])))) : null;
            if (!$this->module->updateSubscriber((int)$this->subscriber['subscriber_id'], $data, $lists)) {
                $this->setSuccessMsg($this->_('Sorry, your changes could not be saved. Please try again later.'));
                $this->alert->setText($this->getSuccessMsg()); // the alert got its text in isValid()
            }
        }
        return Form::render();
    }

    /**
     * Was the form sent successfully during this request?
     * @return bool
     */
    public function isDone(): bool
    {
        return $this->done;
    }
}
