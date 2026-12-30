<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * Checkbox "I would also like to receive the newsletter" for other forms made with FrontendForms, with the link to the
 * privacy notice of the newsletter. Always voluntary and never preselected.
 *
 * File name: OptIn.php
 */

use FrontendForms\InputCheckbox;
use FrontendForms\Link;
use ProcessWire\FrontendNewsletter;

class OptIn extends InputCheckbox
{
    /** @var int[] */
    protected array $listIds;

    /**
     * @param FrontendNewsletter $module
     * @param int[] $listIds lists of the registration
     * @param string $name name of the field in the form
     * @throws \Exception
     */
    public function __construct(FrontendNewsletter $module, array $listIds, string $name = 'newsletter')
    {
        $this->listIds = $listIds;
        parent::__construct($name);
        $link = new Link();
        $module->setPrivacyLink($link);
        $link->setLinkText($this->_('Privacy notice of the newsletter'));
        // several lists: consent is only given for something that is named
        $titles = $module->hasSeveralLists() ? htmlspecialchars($module->getListTitles($listIds), ENT_QUOTES, 'UTF-8') : '';
        $this->setLabel(($titles !== '' ? str_replace('{lists}', $titles, $this->_('I would also like to receive these newsletters: {lists}.')) : $this->_('I would also like to receive the newsletter.'))
            . ' ' . $this->_('I can withdraw my consent at any time.') . ' ' . $link->render());
    }

    /**
     * @return int[]
     */
    public function getListIds(): array
    {
        return $this->listIds;
    }

    /**
     * FrontendForms chooses the markup by the name of the class: the same as for every other checkbox (label after the box)
     * @param array|bool|null $options
     * @return string
     */
    public function className($options = null)
    {
        return $options === null ? 'InputCheckbox' : parent::className($options);
    }
}
