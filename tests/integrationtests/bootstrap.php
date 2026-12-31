<?php

declare(strict_types=1);

/*
 * Bootstrap of the INTEGRATION tests: they use a REAL ProcessWire installation with its database.
 * Run them ONLY in a development installation, never in production. The tests work in a list of their own
 * and delete it afterwards. Emails are not sent. The results do not depend on the website: the settings of the module
 * are the default values and all texts are English while the tests run. Nothing of this is stored.
 *
 * PW_ROOT: folder with the index.php of ProcessWire (default: five folders up from this file).
 *     set PW_ROOT=C:\path\to\site
 *     vendor\bin\phpunit -c phpunit-integration.xml
 */
$pwRoot = getenv('PW_ROOT') ?: dirname(__DIR__, 5);
if (!is_file($pwRoot . '/index.php')) {
    fwrite(STDERR, "No ProcessWire installation found at \"$pwRoot\". Set PW_ROOT.\n");
    exit(1);
}
chdir($pwRoot);
require $pwRoot . '/index.php';
if (!isset($wire) || !$wire->modules->isInstalled('FrontendNewsletter')) {
    fwrite(STDERR, "The module FrontendNewsletter is not installed in \"$pwRoot\".\n");
    exit(1);
}
$GLOBALS['fnlTestWire'] = $wire;

$module = $wire->modules->get('FrontendNewsletter'); // loads the classes

// default settings and no contacts of FrontendForms, only in memory
$suffixes = [''];
foreach ($wire->languages ?: [] as $language) {
    $suffixes[] = '__' . $language->id;
}
$keep = ['roleId' => 0, 'schemaVersion' => 0, 'secretKey' => 0, 'cronKey' => 0];
foreach (array_diff_key(\ProcessWire\FrontendNewsletter::getDefaultConfig(), $keep) as $name => $value) {
    foreach ($suffixes as $suffix) {
        $module->set($name . $suffix, $suffix === '' ? $value : '');
    }
}
foreach (['input_operator', 'input_privacyofficer', 'input_authority'] as $name) {
    foreach ($suffixes as $suffix) {
        $wire->modules->get('FrontendForms')->set($name . $suffix, '');
    }
}

// English texts, also if the default language of the website is translated
$wire->addHookAfter('LanguageTranslator::getTranslation', function (\ProcessWire\HookEvent $event): void {
    if (is_string($event->return)) {
        $event->return = $event->arguments(1);
    }
}, ['priority' => 1000]);

// no email leaves the website, tests that check emails add their own hook
$wire->addHookBefore('WireMail::send', function (\ProcessWire\HookEvent $event): void {
    $event->replace = true;
    $event->return = 1;
}, ['priority' => 1]);

// the tests also count: afterwards the statistics are as they were before
$table = \FrontendNewsletter\Statistics::TABLE;
$statistics = $wire->database->query("SELECT * FROM `$table`")->fetchAll(\PDO::FETCH_NUM);
register_shutdown_function(function () use ($wire, $table, $statistics): void {
    $wire->database->exec("DELETE FROM `$table`");
    $query = $wire->database->prepare("INSERT INTO `$table` (`day`, `list_id`, `metric`, `number`) VALUES (?, ?, ?, ?)");
    foreach ($statistics as $row) {
        $query->execute($row);
    }
});

// the tests register more often than visitors: no limits, except in ProtectionTest
$wire->addHookBefore('FrontendNewsletter::isWithinLimit', function (\ProcessWire\HookEvent $event): void {
    if (empty($GLOBALS['fnlTestLimits'])) {
        $event->replace = true;
        $event->return = true;
    }
});
