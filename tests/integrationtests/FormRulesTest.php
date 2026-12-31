<?php

declare(strict_types=1);

namespace FrontendNewsletter\Tests\Integration;

use FrontendForms\Form;
use FrontendNewsletter\EditForm;
use FrontendNewsletter\LinkForm;
use FrontendNewsletter\Rules;
use FrontendNewsletter\SubscribeForm;
use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendNewsletter;
use Valitron\Validator;

/** The forms accept only values that they offer */
class FormRulesTest extends TestCase
{
    private const SETTINGS = ['askGender', 'salutations', 'userGenderField'];

    private FrontendNewsletter $module;
    /** @var int[] */
    private array $lists = [];
    private array $config = [];

    public static function setUpBeforeClass(): void
    {
        foreach (['SubscribeForm', 'EditForm', 'LinkForm'] as $class) { // loaded by the module only when they are needed
            require_once dirname(__DIR__, 2) . "/src/$class.php";
        }
    }

    protected function setUp(): void
    {
        $this->module = $GLOBALS['fnlTestWire']->modules->get('FrontendNewsletter');
        foreach (self::SETTINGS as $name) {
            $this->config[$name] = $this->module->get($name);
        }
        $this->module->setArray(['askGender' => 'optional', 'salutations' => "Mr & Mrs\nDr. \"X\"", 'userGenderField' => '']);
        foreach (['fnl-test A', 'fnl-test B'] as $title) {
            $this->lists[] = $this->module->subscribers()->saveList(['title' => $title]);
        }
    }

    protected function tearDown(): void
    {
        $this->module->setArray($this->config);
        array_map([$this->module->subscribers(), 'deleteList'], $this->lists);
    }

    /** Are the rules of the field fulfilled? In the same way as in Form::isValid() of FrontendForms */
    private function accepts(Form $form, string $name, mixed $value): bool
    {
        $field = $form->getFormelementByName($name);
        $this->assertIsObject($field, $name);
        $validator = new Validator([$name => $value]);
        foreach ($field->getRules() as $rule => $parameters) {
            $validator->rule($rule, $name, ...$parameters['options']);
        }
        return $validator->validate();
    }

    private function editForm(string $gender = ''): EditForm
    {
        return new EditForm($this->module, ['subscriber_id' => 0, 'firstname' => '', 'lastname' => '', 'gender' => $gender, 'language_id' => 0], $this->lists, [], '/');
    }

    public function testSalutation(): void
    {
        $form = new SubscribeForm($this->module, $this->lists);
        foreach ([...array_keys($this->module->getGenderOptions()), Rules::NOT_SPECIFIED, ''] as $value) {
            $this->assertTrue($this->accepts($form, 'gender', $value), "\"$value\"");
        }
        foreach (['x', 't:Other', '0'] as $value) {
            $this->assertFalse($this->accepts($form, 'gender', $value), $value);
        }
        $this->module->set('askGender', 'required');
        $form = new SubscribeForm($this->module, $this->lists);
        $this->assertFalse($this->accepts($form, 'gender', ''));
        $this->assertTrue($this->accepts($form, 'gender', Rules::NOT_SPECIFIED));
    }

    public function testStoredSalutationThatIsNotOfferedAnyMore(): void
    {
        $this->assertTrue($this->accepts($this->editForm('t:Old'), 'gender', 't:Old'));
        $this->assertFalse($this->accepts($this->editForm(), 'gender', 't:Old'));
    }

    public function testLists(): void
    {
        [$a, $b] = array_map('strval', $this->lists);
        $link = new LinkForm('fnl-test', '/', 'x', 'x', 'x', fn(): bool => true, [$a => 'A', $b => 'B']);
        foreach ([new SubscribeForm($this->module, $this->lists), $this->editForm(), $link] as $form) {
            $this->assertTrue($this->accepts($form, 'lists', [$b]));
            $this->assertTrue($this->accepts($form, 'lists', [$a, $b]));
            foreach ([[$a, '999999'], ['999999'], null, '999999'] as $value) {
                $this->assertFalse($this->accepts($form, 'lists', $value), $form::class . json_encode($value));
            }
        }
    }

    public function testLanguage(): void
    {
        $languages = $this->module->getLanguageTitles();
        if (count($languages) < 2) {
            $this->markTestSkipped('Needs a website with two languages.');
        }
        foreach (array_keys($languages) as $id) {
            $this->assertTrue($this->accepts($this->editForm(), 'language', (string)$id));
        }
        foreach (['999999', 'de', ''] as $value) {
            $this->assertFalse($this->accepts($this->editForm(), 'language', $value), $value);
        }
    }

    public function testMinimumTime(): void
    {
        $before = $this->module->get('minTime');
        $general = (new Form('fnl-test-general'))->getMinTime(); // value of FrontendForms
        try {
            foreach ([[3, 3], ['7', 7], [0, 0], ['0', 0], ['', $general], [null, $general], [999, FrontendNewsletter::MAX_MIN_TIME]] as [$value, $expected]) {
                $this->module->set('minTime', $value);
                $this->assertSame($expected, (new SubscribeForm($this->module, $this->lists))->getMinTime(), var_export($value, true));
            }
            $this->module->set('minTime', 9);
            $this->assertSame(0, $this->editForm()->getMinTime());
        } finally {
            $this->module->set('minTime', $before);
        }
    }
}
