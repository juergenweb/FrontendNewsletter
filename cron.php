<?php namespace ProcessWire;

/**
 * Cron job of FrontendNewsletter: starts scheduled newsletters, sends them in batches and deletes expired data.
 * Run it every minute from the command line, e.g. (Linux crontab):
 *
 *   * * * * * php /path/to/site/modules/FrontendNewsletter/cron.php >/dev/null 2>&1
 *
 * The interval between two batches is set in the module configuration. As long as this cron job runs, LazyCron
 * does nothing; if it stops, LazyCron takes over again.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403); // never through the browser (use the webcron URL of the module configuration instead)
    exit;
}

include dirname(__DIR__, 3) . '/index.php'; // bootstrap ProcessWire

/** @var FrontendNewsletter $newsletter */
$newsletter = $modules->get('FrontendNewsletter');
$result = $newsletter->runCron();
echo sprintf("%s FrontendNewsletter: %d email(s), %d deletion(s)\n", date('Y-m-d H:i:s'), $result['mails'], $result['deletions']);
