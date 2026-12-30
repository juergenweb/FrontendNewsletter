<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use FrontendNewsletter\SubscriberRepository as Repository;
use PHPUnit\Framework\TestCase;
use ProcessWire\Field;
use ProcessWire\FrontendNewsletter;
use ProcessWire\User;

/**
 * Data of logged-in users in the form. The fields and the user are created for the test and deleted afterwards.
 */
class UserDataTest extends TestCase
{
    private static array $fields = [];
    private FrontendNewsletter $module;
    private User $user;
    private User $before;
    private array $config = [];

    public static function setUpBeforeClass(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        $wire->modules->install('FieldtypeOptions');
        $fieldgroup = $wire->templates->get('user')->fieldgroup;
        foreach (['fnl_test_first' => 'FieldtypeText', 'fnl_test_last' => 'FieldtypeText', 'fnl_test_title' => 'FieldtypePageTitle', 'fnl_test_area' => 'FieldtypeTextarea', 'fnl_test_url' => 'FieldtypeURL',
            'fnl_test_pages' => 'FieldtypePage', 'fnl_test_page' => 'FieldtypePage', 'fnl_test_options' => 'FieldtypeOptions', 'fnl_test_anrede' => 'FieldtypeText', 'fnl_test_gender' => 'FieldtypeOptions'] as $name => $type) {
            $field = $wire->wire(new Field());
            $field->name = $name;
            $field->type = $wire->modules->get($type);
            if ($type === 'FieldtypePage') {
                $field->set('derefAsPage', $name === 'fnl_test_page' ? 1 : 0); // one page or several
            }
            $field->save();
            if ($name === 'fnl_test_gender') {
                $field->type->manager->setOptionsString($field, "1=Herr\n2=Frau\n3=Divers\n4=Familie & Co", false);
                $field->save();
            }
            $fieldgroup->add($field);
            self::$fields[] = $field;
        }
        $fieldgroup->save();
    }

    public static function tearDownAfterClass(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        $fieldgroup = $wire->templates->get('user')->fieldgroup;
        foreach (self::$fields as $field) {
            $fieldgroup->remove($field);
        }
        $fieldgroup->save();
        foreach (self::$fields as $field) {
            $wire->fields->delete($field);
        }
    }

    protected function setUp(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        $this->module = $wire->modules->get('FrontendNewsletter');
        foreach (['askGender' => 'optional', 'nameFields' => 'optional', 'userGenderField' => 'fnl_test_gender',
            'salutations' => '', 'notSpecified' => '', 'userFirstnameField' => 'fnl_test_first', 'userLastnameField' => 'fnl_test_last'] as $name => $value) {
            $this->config[$name] = $this->module->get($name);
            $this->module->set($name, $value);
        }
        $this->before = $wire->user;
        $this->user = $wire->users->add('fnl-test-user');
        $this->user->setAndSave(['email' => 'fnl-test-user@example.com', 'fnl_test_first' => 'Anna', 'fnl_test_last' => "O'Neil & Co", 'fnl_test_gender' => 2]);
        $this->user = $wire->pages->getFresh($this->user->id);
        $wire->users->setCurrentUser($this->user);
    }

    protected function tearDown(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        $wire->users->setCurrentUser($this->before);
        $wire->users->delete($this->user);
        $this->module->setArray($this->config);
    }

    public function testSuitableFieldsCanBeChosen(): void
    {
        $form = $GLOBALS['fnlTestWire']->modules->get('InputfieldForm');
        $this->module->getModuleConfigInputfields($form);
        $first = $form->getChildByName('userFirstnameField')->getOptions();
        foreach (['userFirstnameField', 'userLastnameField'] as $name) {
            foreach (array_filter(array_keys($form->getChildByName($name)->getOptions())) as $field) {
                $this->assertContains($GLOBALS['fnlTestWire']->fields->get($field)->type->className(), ['FieldtypeText', 'FieldtypeTextLanguage']);
            }
        }
        $gender = $form->getChildByName('userGenderField')->getOptions();
        $this->assertArrayHasKey('fnl_test_first', $first);
        $this->assertArrayNotHasKey('fnl_test_gender', $first);
        $this->assertArrayNotHasKey('email', $first);
        $this->assertArrayHasKey('fnl_test_gender', $gender);
        $this->assertArrayNotHasKey('roles', $gender);
    }

    public function testTheListForTheGenderIsSorted(): void
    {
        $form = $GLOBALS['fnlTestWire']->modules->get('InputfieldForm');
        $this->module->getModuleConfigInputfields($form);
        $names = array_keys($form->getChildByName('userGenderField')->getOptions());
        $this->assertSame(['fnl_test_gender', 'fnl_test_anrede', 'fnl_test_options', 'fnl_test_page', 'fnl_test_first', 'fnl_test_last'],
            array_values(array_filter($names, fn($name) => str_starts_with((string)$name, 'fnl_test_'))));
    }

    public function testMappedFieldsAreRead(): void
    {
        $this->assertSame(['email' => 'fnl-test-user@example.com', 'gender' => $this->option(2), 'firstname' => 'Anna', 'lastname' => "O'Neil & Co"], $this->module->getUserData());
    }

    private function option(int $id): string
    {
        return 'o' . $GLOBALS['fnlTestWire']->fields->get('fnl_test_gender')->id . '-' . $id;
    }

    public function testTheFormOffersTheOptionsOfTheField(): void
    {
        $this->assertSame([$this->option(1) => 'Herr', $this->option(2) => 'Frau', $this->option(4) => 'Familie & Co'], $this->module->getGenderOptions());
        $this->user->fnl_test_gender = 3;
        $this->assertSame('none', $this->module->getUserData()['gender'], 'not specified');
        $html = $this->module->render();
        $this->assertStringNotContainsString('Divers', $html);
        $this->assertMatchesRegularExpression('/<option[^>]*value="none"[^>]*selected/', $html);
        $this->assertStringContainsString('Familie &amp; Co', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    public function testTheSalutationFitsTheOption(): void
    {
        [$ms, $mr] = [$this->module->getSalutation('f'), $this->module->getSalutation('m')];
        $this->assertSame([$mr, $ms, '', 'Familie & Co', ''], array_map(fn($key) => $this->module->getSalutation($key),
            [$this->option(1), $this->option(2), $this->option(3), $this->option(4), $this->option(99)]));
        $this->assertSame('Divers', $this->module->getGenderText($this->option(3)));
    }

    public function testTextsOfAnImportFindTheOption(): void
    {
        $this->assertSame([$this->option(2), $this->option(2), '', $this->option(1), '', ''],
            array_map(fn($text) => $this->module->getGenderKey($text), ['Frau', 'w', 'divers', $this->option(1), 'o1-99', 'xyz']));
    }

    public function testPagesAsOptions(): void
    {
        $wire = $GLOBALS['fnlTestWire'];
        $field = $wire->fields->get('fnl_test_page');
        $field->set('parent_id', 1);
        $field->set('inputfield', 'InputfieldSelect');
        $field->save();
        $this->module->set('userGenderField', 'fnl_test_page');
        $options = $this->module->getGenderOptions();
        $this->assertNotEmpty($options);
        foreach ($options as $key => $title) {
            $this->assertMatchesRegularExpression('/^p\d+$/', $key);
            $this->assertSame($title, $this->module->getGenderText($key));
        }
    }

    public function testATextFieldOffersMsAndMr(): void
    {
        $this->module->set('userGenderField', 'fnl_test_anrede');
        $this->assertSame(['f', 'm'], array_keys($this->module->getGenderOptions()));
        $this->user->set('fnl_test_anrede', 'weiblich');
        $this->assertSame('f', $this->module->getUserData()['gender']);
        $this->module->set('salutations', "Mrs\nMr\nDr.\nRather not");
        $this->assertSame(['f' => 'Mrs', 'm' => 'Mr', 't:Dr.' => 'Dr.', 't:Rather not' => 'Rather not'], $this->module->getGenderOptions());
        foreach (['dr.' => 't:Dr.', 'Divers' => 'none', 'd' => 'none', 'nonsense' => '', '' => ''] as $text => $key) {
            $this->user->set('fnl_test_anrede', $text);
            $this->assertSame($key, $this->module->getUserData()['gender'], (string)$text);
        }
        $this->assertSame(['Mrs', 'Dr.'], [$this->module->getSalutation('f'), $this->module->getSalutation('t:Dr.')]);
    }

    public function testOwnTextForNotSpecified(): void
    {
        $this->module->set('userGenderField', 'fnl_test_anrede');
        $this->module->set('salutations', "Madame\nMonsieur\nNon précisé");
        $this->module->set('notSpecified', 'Non précisé');
        $this->assertSame(['t:Madame' => 'Madame', 't:Monsieur' => 'Monsieur'], $this->module->getGenderOptions());
        $this->assertSame('', $this->module->getSalutation('t:Non précisé'));
        $this->user->set('fnl_test_anrede', 'non précisé');
        $this->assertSame('none', $this->module->getUserData()['gender']);
        $this->module->set('userGenderField', 'fnl_test_gender'); // also for the options of a field
        $this->module->set('notSpecified', 'Familie & Co');
        $this->assertNotContains('Familie & Co', $this->module->getGenderOptions());
    }

    public function testNotSpecifiedIsNotStored(): void
    {
        $this->assertSame('', $this->module->getGenderKey('none'));
        $this->assertStringContainsString('value="none"', $this->module->render(), 'also if the salutation is optional');
    }

    public function testWithoutMappingOnlyTheAddress(): void
    {
        $this->module->setArray(['userGenderField' => '', 'userFirstnameField' => '', 'userLastnameField' => 'does_not_exist']);
        $this->assertSame(['email' => 'fnl-test-user@example.com', 'gender' => '', 'firstname' => '', 'lastname' => ''], $this->module->getUserData());
    }

    public function testGuestsGetAnEmptyForm(): void
    {
        $GLOBALS['fnlTestWire']->users->setCurrentUser($GLOBALS['fnlTestWire']->users->getGuestUser());
        $this->assertSame('', implode('', $this->module->getUserData()));
    }

    public function testTheFormIsFilledInOnlyWithWhatItAsksFor(): void
    {
        $html = $this->module->render();
        $this->assertMatchesRegularExpression('/<option[^>]*value="' . $this->option(2) . '"[^>]*selected|<option[^>]*selected[^>]*value="' . $this->option(2) . '"/', $html);
        $this->assertStringContainsString('value="Anna"', $html);
        $this->assertStringContainsString('value="fnl-test-user@example.com"', $html);
        $this->module->setArray(['askGender' => '', 'nameFields' => '']);
        $html = $this->module->render();
        $this->assertStringNotContainsString('Anna', $html);
        $this->assertStringNotContainsString($this->option(2), $html);
    }

    public function testTheGenderIsStoredAndRemovedOnUnsubscribing(): void
    {
        $repository = $this->module->subscribers();
        $list = $repository->addList('fnl-test');
        try {
            $this->module->importSubscribers([['email' => 'fnl-test-user@example.com', 'lastname' => 'Doe', 'gender' => 'Frau']], $list);
            $row = $repository->findByEmail($list, 'fnl-test-user@example.com');
            $this->assertSame($this->option(2), $row['gender']);
            $mail = $this->module->createNewsletterMail(['subject' => 'Hi {gender} {lastname}', 'body' => 'x', 'page_id' => 0, 'link_text' => ''], $row, 'https://example.com/');
            $this->assertSame('Hi ' . $this->module->getSalutation('f') . ' Doe', $mail->subject);
            $repository->unsubscribe((int)$row['id']);
            $this->assertSame('', $repository->find((int)$row['id'])['gender']);
        } finally {
            $row = $repository->findByEmail($list, 'fnl-test-user@example.com');
            $row && $repository->delete((int)$row['id']);
            $GLOBALS['fnlTestWire']->database->exec('DELETE FROM `' . Repository::TABLE_LISTS . '` WHERE `id` = ' . $list);
        }
    }
}
