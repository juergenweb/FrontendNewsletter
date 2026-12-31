<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * The registration form of the newsletter (FrontendForms)
 *
 * File name: SubscribeForm.php
 */

use FrontendForms\Button;
use FrontendForms\Email;
use FrontendForms\Form;
use FrontendForms\InputCheckbox;
use FrontendForms\InputCheckboxMultiple;
use FrontendForms\Link;
use FrontendForms\Name;
use FrontendForms\Privacy;
use FrontendForms\Select;
use FrontendForms\Surname;
use ProcessWire\FrontendNewsletter;

class SubscribeForm extends Form
{
    protected FrontendNewsletter $module;
    /** @var int[] lists of the form, visitors choose if there are several */
    protected array $listIds;

    /**
     * @param FrontendNewsletter $module
     * @param int[] $listIds
     * @param string $id id of the form on the page
     * @throws \Exception
     */
    public function __construct(FrontendNewsletter $module, array $listIds, string $id = 'fnl-subscribe')
    {
        $this->module = $module;
        $this->listIds = $listIds;
        parent::__construct($id);
        $minTime = $module->getMinTime();
        if ($minTime !== null) { // null: the value of FrontendForms
            $this->setMinTime($minTime);
        }

        $user = $module->isPageCachedForUsers() ? ['email' => '', 'gender' => '', 'firstname' => '', 'lastname' => ''] : $module->getUserData(); // of the logged-in user, empty for guests
        if ((string)$module->get('askGender') !== '') {
            $this->addGender($user['gender']);
        }
        if ((string)$module->get('nameFields') !== '') {
            $this->addNames($user);
        }

        $email = new Email('email');
        $email->setRule('required'); // the rules email and emailDNS come with the class Email
        $email->setRule('lengthMax', 190);
        $email->setAttribute('autocomplete', 'email');
        if ($user['email'] !== '') {
            $email->setDefaultValue($user['email']);
        }
        $this->add($email);

        if (count($listIds) > 1) {
            $this->addLists([]); // nothing preselected: consent has to be active
        }

        $link = new Link();
        $module->setPrivacyLink($link);
        $link->setLinkText($this->_('privacy notice of the newsletter'));
        $notice = new InputCheckbox('notice');
        $notice->setLabel(sprintf($this->_('I accept the %s'), $link->render()));
        $notice->setRule('required')->setCustomMessage($this->_('You have to accept the privacy notice of the newsletter.'));
        $this->add($notice);

        // the general privacy policy of the site, its link comes from the configuration of FrontendForms
        $privacy = new Privacy('privacy');
        $label = (string)$privacy->getLabel()->getText();
        $position = strpos($label, ' (<a');
        $privacy->setLabel($this->_('I accept the general privacy policy') . ($position !== false ? substr($label, $position) : ''));
        $this->add($privacy);
        // the CAPTCHA before the checkboxes, so that they stand together
        $this->setCaptchaPosition('notice', 'before');

        $button = new Button('submit');
        $button->setAttribute('value', $this->_('Subscribe'));
        $this->add($button);

        // the same message for every address: nobody can find out who is subscribed
        $this->setSuccessMsg($this->_('Thank you! If this address is not subscribed yet, you will receive an email in a moment. Please confirm your subscription with the link in it.'));
    }

    /**
     * @param string $value preselected salutation, '' for none
     * @throws \Exception
     */
    protected function addGender(string $value): void
    {
        $gender = new Select('gender');
        $escape = fn(string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); // FrontendForms outputs both as HTML
        $gender->setLabel($escape($this->module->getGenderLabel() ?? $this->_('Salutation')));
        $gender->addEmptyOption($this->_('Please select'));
        $options = $this->module->getGenderOptions();
        if ($value !== '' && $value !== Rules::NOT_SPECIFIED && !isset($options[$value]) && $this->module->getGenderText($value) !== '') {
            $options[$value] = $this->module->getGenderText($value); // stored, but not offered any more
        }
        foreach ($options as $key => $text) {
            $gender->addOption($escape($text), (string)$key);
        }
        $gender->addOption($escape($this->module->getNotSpecifiedText()), Rules::NOT_SPECIFIED); // nobody has to tell the gender
        if ($this->module->get('askGender') === 'required') {
            $gender->setRule('required');
        }
        // an empty value is only checked by the rule required. subscribe() and updateSubscriber() check the value too
        $gender->setRule('in', [...array_map('strval', array_keys($options)), Rules::NOT_SPECIFIED], true);
        $gender->setAttribute('autocomplete', 'honorific-prefix');
        if ($value !== '') {
            $gender->setDefaultValue($value);
        }
        $this->add($gender);
    }

    /**
     * @param array $values firstname, lastname
     * @throws \Exception
     */
    protected function addNames(array $values): void
    {
        foreach ([['firstname', Name::class, $this->_('First name'), 'given-name'],
            ['lastname', Surname::class, $this->_('Last name'), 'family-name']] as [$name, $class, $label, $autocomplete]) {
            $field = new $class($name); // comes with the rule firstAndLastname
            $field->setLabel($label);
            if ($this->module->get('nameFields') === 'required') {
                $field->setRule('required');
            }
            $field->setRule('lengthMax', 128);
            [$pattern, $title] = [$field->getAttribute('pattern'), $field->getAttribute('title')];
            $field->setRule('regex', Rules::NAME_PATTERN)->setCustomMessage($this->_('Please enter a name without a web address, and a space after abbreviations, for example "Dr. med.".'));
            $field->setAttribute('title', $title)->setAttribute('pattern', $pattern); // the browser still checks the characters of the name
            $field->setAttribute('autocomplete', $autocomplete);
            if ($values[$name] !== '') {
                $field->setDefaultValue($values[$name]);
            }
            $this->add($field);
        }
    }

    /**
     * Checkboxes for the lists of the form
     * @param int[] $checked lists that are preselected
     * @throws \Exception
     */
    protected function addLists(array $checked): void
    {
        $lists = new InputCheckboxMultiple('lists');
        $lists->setLabel($this->_('Newsletters'));
        $lists->alignVertical();
        $offered = array_intersect_key($this->module->getLists(), array_flip($this->listIds));
        foreach ($offered as $listId => $list) {
            $text = htmlspecialchars($list['title'], ENT_QUOTES, 'UTF-8');
            $lists->addOption($text . ($list['description'] !== '' ? ' <small>' . htmlspecialchars($list['description'], ENT_QUOTES, 'UTF-8') . '</small>' : ''), (string)$listId);
        }
        if ($checked) {
            $lists->setDefaultValue(array_map('strval', $checked));
        }
        $lists->setRule('required')->setCustomMessage($this->_('Please choose at least one newsletter.'));
        $lists->setRule('subset', array_map('strval', array_keys($offered)));
        $this->add($lists);
    }

    /**
     * Validate, register the address, send the confirmation email and render the form or the message
     * @return string
     * @throws \Exception
     */
    public function render(): string
    {
        if ($this->isValid()) {
            $lists = count($this->listIds) > 1 // only lists that the form offers
                ? array_values(array_intersect($this->listIds, array_map('intval', (array)($this->getValue('lists') ?? [])))) : $this->listIds;
            $ok = $lists && $this->module->subscribe([
                'email' => (string)$this->getValue('email'),
                'firstname' => (string)($this->getValue('firstname') ?? ''),
                'lastname' => (string)($this->getValue('lastname') ?? ''),
                'gender' => (string)($this->getValue('gender') ?? ''),
            ], $lists);
            if (!$ok) {
                $this->setSuccessMsg($this->_('Sorry, your subscription could not be processed. Please try again later.'));
                $this->alert->setText($this->getSuccessMsg()); // the alert got its text in isValid()
            }
        }
        return parent::render();
    }
}
