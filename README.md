# FrontendNewsletter

Newsletter subscriptions for ProcessWire, based on [FrontendForms](https://github.com/juergenweb/FrontendForms).

## Features

- Admin page *Setup > Newsletter*: write newsletters in an editor, link a page, preview, test email
- Sending in batches by cron job of the server, webcron URL or LazyCron, with progress, stop and continue, at once or at a planned time
- Anonymous statistics with charts, without tracking
- Snippets: store recurring texts once and insert them in any newsletter
- Link "View in browser" in every newsletter
- Several lists, for example news and offers: visitors choose when they subscribe, you choose when you send
- Subscribers: search, filter, add by hand, delete, CSV import and export
- Registration form with the validation and spam protection of FrontendForms, works without JavaScript
- Double opt-in: the subscription only counts after the link in the email and the button on the page that opens
- Optional welcome email after the confirmation
- Personal link "Change your data": subscribers change salutation, name, language and lists themselves
- Personal unsubscribe link, also as one-click unsubscribe (RFC 8058)
- The form shows the same message for every address, so nobody can find out who is subscribed
- Data protection: only active subscribers are stored permanently, all other data is deleted automatically
- Privacy notice of the newsletter with a required checkbox: ready-made text with placeholders or an own text (CKEditor)
- Emails in the HTML templates of FrontendForms, texts per language

## Screenshots

| Setup > Newsletter | Newsletter in the editor |
|---|---|
| ![List of the newsletters](images/newsletters.png) | ![Editor with snippets and languages](images/editor.png) |

| Copy texts and images of a page | Preview of the newsletter |
|---|---|
| ![Texts and images of the linked page](images/page-content.png) | ![Preview of the newsletter](images/preview.png) |

| Check before the sending | Sending in batches |
|---|---|
| ![Check list above the button to send](images/check.png) | ![Progress of the sending](images/sending.png) |

| Subscribers | Statistics |
|---|---|
| ![List of the subscribers](images/subscribers.png) | ![Statistics with charts](images/statistics.png) |

| Welcome email | Module configuration |
|---|---|
| ![Preview of the welcome email](images/welcome-email.png) | ![Module configuration with tabs](images/configuration.png) |

The names and addresses in the pictures are invented.

## Requirements

- ProcessWire 3.0.200 or newer
- PHP 8.1 or newer
- FrontendForms 3.2.0 or newer
- LazyCron (part of ProcessWire)

## Installation

1. Copy the folder `FrontendNewsletter` to `site/modules/`.
2. Install the module under *Modules > Refresh*.
3. Show the form in a template file:

```php
<?= $modules->get('FrontendNewsletter')->render() ?>
```

4. Choose this page in the module configuration under *Links > Page of the links in the emails*. The buttons to confirm and to unsubscribe then appear in the design of your site. On a page without the form, the module shows a simple page of its own.

## Lists

*Setup > Newsletter > Lists*. With one list (the default) nothing changes for visitors. As soon as the form offers several lists, visitors choose with checkboxes, at least one. Nothing is preselected, because consent has to be given actively.

- The default list is called *General* (translated). It can be renamed, but not deleted. It is preselected in the backend, never in the registration form.
- Title and description have one value per language.
- One confirmation email and one click confirm all chosen lists. The email and the page of the link name them (placeholder `{lists}` in an own text).
- A newsletter goes to one or more lists. Who has subscribed to several of them gets it once.
- The unsubscribe page shows all subscriptions of the person, those of the newsletter are preselected. The unsubscribe button of the email program ends the lists of the newsletter.
- A list that is not offered in the form is for people you add yourself or for a form of its own.
- Deleting a list deletes its subscriptions, and people without another list with all data. It is refused while a newsletter to this list is not completely sent.

```php
<?= $modules->get('FrontendNewsletter')->render(2) ?>       // form for the list with the ID 2 only
<?= $modules->get('FrontendNewsletter')->render([1, 3]) ?>  // choice of these lists
```

## Checkbox in other forms

Every form made with FrontendForms can offer the newsletter with a checkbox, for example a contact form:

```php
$newsletter = $modules->get('FrontendNewsletter');

$form->add($newsletter->getOptIn());            // before the button; getOptIn([1, 3]) for certain lists

if ($form->isValid()) {
    // ... your own code
    $newsletter->subscribeOptIn($form);         // only does something if the box was ticked
}
echo $form->render() . $newsletter->renderPrivacyDialog();
```

- The checkbox is voluntary and never preselected. It links to the privacy notice of the newsletter, which you maintain in one place only.
- The person gets the usual confirmation email, and the success message of the form mentions it. The subscription is only valid after the click in it.
- The fields `email`, `firstname` (or `name`), `lastname` (or `surname`) and `gender` of the form are used, names and salutation only if the newsletter asks for them too. Other sources: `subscribeOptIn($form, ['email' => $address])`.
- Do not make anything depend on the checkbox, e.g. the participation in a prize draw. Otherwise the consent may not be voluntary.
- The privacy notice of the other form should mention that the data is also used for the newsletter if the box is ticked.

## Protection of the form

- **Registrations per IP address:** 20 per hour, can be changed in the module configuration (0: no limit). Choose a higher number for events where many people subscribe with the same connection, or if all visitors reach the website through a proxy. Addresses of the local network are not counted.
- **Minimum time:** the registration form can be sent after 3 seconds at the earliest, can be changed in the module configuration (0: no check, empty: the value of FrontendForms). The forms for confirming, unsubscribing and changing data have no minimum time.
- **Confirmation emails per mailbox:** 5 per day, also with variants like `name+1@example.com`. Subscribers that you add by hand are not limited.
- **Names:** web addresses are refused, because the name is part of the confirmation email.
- **CAPTCHA:** recommended in addition, in the settings of FrontendForms.
- **Domains:** enter the domains of the website in `$config->httpHosts` (`site/config.php`). The module warns superusers if they are missing.

Both limits store only a code (HMAC) calculated from the IP address or the email address. The sample privacy notice mentions it. If you use an own text, add a sentence about it. Change the limits with a hook: `FrontendNewsletter::isWithinLimit`.

## Welcome email

Switched off by default: *Send a welcome email* in the module configuration. New subscribers then get an email at once after they have confirmed their subscription. It looks like a newsletter and has the same links at the end.

- The text of the module explains these links and names only what is really possible on your website, for example no salutation if nobody is asked for it. Subject and text can be changed per language.
- Placeholders: `{gender}`, `{firstname}`, `{lastname}`, `{email}`, `{lists}`, `{changeable}`, `{deletion}`, `{latestnewsletter}` (link to the last newsletter sent to one of the chosen lists), `{operator}`, `{contactemail}`, `{unsubscribeddays}`.
- It is not sent to imported subscribers, to people whom you activate by hand without a confirmation email, or if somebody who is already subscribed adds another newsletter.
- *Preview and test email* in the configuration shows it with sample data.
- If it cannot be sent, the subscription is confirmed all the same. The error is in the log `frontendnewsletter`.

## Logged-in users

Choose the fields of the user template with the gender, the first name and the last name under *Registration > Logged-in users* in the module configuration. The form is then filled in for logged-in users, also with the email address of the account. Only fields that the form asks for are filled in and stored. On pages whose template cache also applies to logged-in users, the form stays empty, because everybody gets the same copy of the page. The lists for the names show only text fields (Text, multi-language text). 

For the gender there are these fields, fields with a name like `gender`, `geschlecht`, `anrede` or `salutation` come first in the list:

| Field | Selection in the form |
|---|---|
| Options (recommended) | the options of the field, with its label |
| Page reference (single page) | the selectable pages of the field, with its label |
| Text, or no field | the list *Salutations* of the module configuration, one entry per line, prefilled with Ms and Mr. The entry with the same text as in the user account is chosen, texts like Frau, Herr, w or m are recognised too |

The form always offers an option without a salutation, its text is a setting of its own (*Option without a salutation*, prefilled with "Not specified"). Nothing is stored then and `{gender}` stays empty. Options like "Divers" are not shown, for users with such an option this one is chosen. If a text matches no entry, nothing is chosen. Both settings have one value per language.

In the emails `{gender}` becomes Ms or Mr for options like "Frau" or "male". All other options are used as they are.

## Writing newsletters

*Setup > Newsletter > New newsletter*. Choose a page and the newsletter gets a button that opens it. The preview shows the email exactly as it arrives, in the chosen email template. The button takes its look from the CSS rule `a.button` of the email template, or gets the *Color of the button* from the module configuration. *Save and send test email* sends it with sample data to one address.

### Several languages

On a multi-language website the subject, the text and the text of the button have one tab per language (tabs need the core module LanguageTabs, otherwise the fields are shown one below the other). Subscribers get the newsletter in the language of their registration. If the text is missing in this language, they get the whole newsletter in the default language. The preview and the test email are available in every language.

### Snippets

Texts that you need again and again (closing phrase, opening hours, contact data) are stored under *Setup > Newsletter > Snippets*, on multi-language websites with one text per language. Above the editor of a newsletter you choose a snippet and click on *Insert*:

- It is inserted at the position of the cursor, existing text stays. If the cursor has not been in the editor yet, it is added at the end.
- The language is that of the open tab. If the snippet has no text in this language, the text of the default language is inserted and a note says so.
- Placeholders like `{firstname}` work as in the rest of the newsletter.
- It is a copy: later changes of the snippet do not change existing newsletters.

What is the same in every newsletter belongs into the email template instead.

### Copying texts of the linked page

If a page is chosen, *Copy texts and images of this page* shows its filled text fields (Text, Textarea, CKEditor, TinyMCE) with a preview. The chosen ones are inserted at the position of the cursor, existing text stays. A button uses the page title as the subject, and on multi-language websites the language can be chosen: the text is inserted in the tab of this language.

- Only fields that the editor may see are offered.
- Texts and images in repeaters (Repeater, Repeater Matrix, Fieldset (Page), also nested) are offered for every published item, e.g. "Blocks 2: Text".
- Formatting, links and images are kept, their addresses are completed (`https://...`).
- Scripts, forms and embedded videos are removed, because email programs block them.
- It is a copy: later changes of the page do not change the newsletter.

### Images of the linked page

The images of all image fields of the page are shown as thumbnails. Choose one or more, a size (full width, half width or small) and whether they link to the page, then insert them. Full width means at most 560 pixels in width and height, so photos in portrait format do not fill the whole screen. Nothing is cut off.

- The newsletter gets smaller copies, the originals stay as they are. The description of the image is the alternative text.
- WebP images are inserted as JPG, or as PNG if they are transparent. SVG files are not offered: some email programs show neither of them. Animated GIF files are inserted as they are.
- Images are loaded from the website, not attached. If you delete an image from the page (or its variations), it is also missing in newsletters that have already been sent. The copies of WebP images (`*-fnl-webp*.jpg` or `.png`) are deleted with the page.
- Images of pages with protected files (`$config->pagefileSecure`) are not offered, because the subscribers could not load them.

### Own images

*Own images* is for images that are not on the linked page: drag them into the area or choose them, then insert them like the images of the page. They can be uploaded before the newsletter is saved.

- The first upload creates a hidden page below *Setup > Newsletter* for the images of this newsletter. Visitors cannot open the page, but the files are public, also with `$config->pagefileSecure`: the email programs have to load them.
- JPG, PNG, GIF and WebP are allowed. Images are reduced to 1600 pixels, WebP is converted to JPG or PNG.
- *Crop, describe or delete images* opens the image field in the page editor. Users without the superuser role need the permission `page-edit` for it.
- The images are deleted with the newsletter. The module asks before, because they are then missing in emails that have already been sent. Images of a newsletter that was never saved are deleted after a day.
- Uninstalling the module deletes all these pages, the template `frontend-newsletter-images` and the field `frontend_newsletter_images`.

### Edit images

Every image in the editor has a button *Edit image*. It opens the image dialog of ProcessWire: crop, resize, rotate, align, caption and description. A double click does the same.

- The original on the page is not changed. The result only applies to this newsletter.
- Images keep twice the pixels (*HiDPI/Retina* in the dialog), so they are sharp on phones.
- The button is only a tool of the editor and never part of the email.
- Users without the superuser role need the permission `page-edit` for the dialog. Without it there is no button.

### Position of images

With *Edit image* you align an image left, centered or right. The text flows around images on the left and on the right, a centered image stands in a line of its own. This also works for images with a caption. On smartphones little space is left for the text next to a wide image, so use small images for it.

### Placeholders

| Placeholder | Content |
|---|---|
| `{gender}` | salutation in the language of the recipient, an unknown one leaves no gap |
| `{firstname}`, `{lastname}`, `{email}` | data of the recipient, an unknown name leaves no gap |
| `{pagelink}` | button to the linked page, otherwise added at the end |
| `{browserlink}` | link *View in browser*, otherwise added at the beginning or the end (module configuration) |
| `{privacylink}` | link *Data protection* to the privacy notice (or the page chosen for it), otherwise added at the end |
| `{editlink}` | personal link *Change your data*, otherwise added at the end (can be switched off in the module configuration) |
| `{unsubscribelink}` | personal unsubscribe link, otherwise added at the end |

### Who has access

Superusers and users with the role `frontendnewsletter-manager`. The module creates this role when it is installed. Give it to a user under *Access > Users*. Other roles have no access, even with the permission `frontend-newsletter`.

- The role contains the permission `page-edit`, because ProcessWire needs it to choose a linked page. Users can only change pages if a template allows it for this role (*Setup > Templates > Access*).
- Data protection requests need the permission `fnl-privacy` in addition. The settings of the module can only be changed by superusers.
- Uninstalling the module removes the role from all users and deletes it. The users stay.
- If a role with this name already exists, the module uses it, adds only its own permission and shows a note (add `page-edit` yourself if it is missing). Uninstalling the module then removes this permission, but not the role.

### View in browser

The link opens the newsletter on your website, in the design and the language of the email. It is the same for all recipients of a language and may be passed on: the page contains no name, no email address and no unsubscribe link. The address is signed and cannot be guessed, search engines do not index the page. The link works until the newsletter is deleted. Links in test emails show the last saved version of the draft.

### Change your data

Every newsletter contains a personal link to a form with the stored data. Subscribers can change salutation, name, language and their lists there. The unsubscribe page links to it too.

- The links in the emails jump to the form (`#fnl-link`), 90 pixels below the top of the window because of fixed headers. Another distance in your CSS: `#fnl-link { scroll-margin-top: 140px !important; }`
- A new list is active at once: the address is already confirmed. A list that is unchecked is unsubscribed. At least one has to stay, to leave all of them there is the unsubscribe link below the form.
- The form shows the lists of the registration form and those the person already receives.
- A note above the form names the fields that can be changed, only those that are shown.
- The email address cannot be changed. A new address needs a registration with double opt-in.
- The link is signed and works as long as there is an active subscription. Whoever has the email can open it, also after it was forwarded, just like the unsubscribe link.
- To switch it off: *Subscribers may change their data themselves* in the module configuration. Links in emails that were already sent then no longer work.

## Sending

*Send now* below the editor queues the newsletter for all active subscribers of its lists. It is sent in batches, by default 10 emails every 15 minutes (up to 960 per day). Size and interval can be changed in the module configuration. A newsletter that is being sent or was sent cannot be changed any more.

### Check before the sending

Above *Send now* there is a check of the last saved version:

- **Errors** block the sending: the subject or the text is missing, or the chosen lists have no active subscribers.
- **Warnings** do not block it, but the module asks once more before sending or scheduling: no test email since the last change, a missing translation for subscribers with this language, a linked page that is not public, unknown placeholders such as `{fistname}`, images without a description, images of this website with 1 MB or more.
- *Check links* opens every link once (all languages and the linked page) and reports those that do not work. The result counts until the newsletter is changed. Some websites refuse such requests, open these links yourself. Except for your own website, addresses in the local network are not opened. Needs the PHP extension curl.

Hooks can add own checks: `checkNewsletter` returns a list of `['type' => 'error'|'warning'|'ok', 'text' => '...']`.

### Planned time

*Schedule sending* starts the newsletter at a date and time (time zone of the website). The first run of the cron job after this time starts it, so a cron job is recommended: with LazyCron it starts with the first page view. Who is subscribed at this time gets the newsletter. A scheduled newsletter cannot be changed, cancel the schedule to edit it. If there are no active subscribers at the planned time, it becomes a draft again.

### Cron job

One of these starts the batches:

1. Cron job of the server (recommended), every minute: `* * * * * php /path/to/site/modules/FrontendNewsletter/cron.php >/dev/null 2>&1`
2. Webcron service such as cron-job.org, every minute: the URL with the secret key is shown in the module configuration.
3. Without a cron job, or if it stops: LazyCron on page views.

The module keeps to the interval, also if it is called more often. An email that cannot be sent is tried 3 times in different batches. After that it counts as failed and can be sent again with a button. Who unsubscribes before the turn gets nothing. The queue contains only the id of the subscription and every row is deleted as soon as the email is sent.

If a run is aborted, its last email may arrive twice.

## Statistics

*Setup > Newsletter > Statistics*, for a period (30 days to the whole time) and for one or all lists:

- Active subscribers with the change since a month ago, new and ended subscriptions, confirmation rate, sent and failed emails
- Charts with data tables: active subscribers, registrations and unsubscriptions per day or month, subscribers per list and language
- Results per newsletter: recipients, sent, failed, duration and how many people unsubscribed with its link

The module does not record openings or clicks. It stores only numbers per day and list, so they stay when the data of the subscribers is deleted. The confirmation rate counts a confirmation on the day of the registration, so it is still rising for the last days. The number of active subscribers is stored once a day by the cron job (or LazyCron) and when the page is opened.

## Adding a subscriber by hand

*Setup > Newsletter > Subscribers > Add subscriber*. The page asks for the same data as the registration form.

- **Confirmation email** (recommended): the person gets the usual email in the chosen language and is active after confirming it. This way the consent can be proved. It also works for addresses that have unsubscribed.
- **Active at once**: without an email, only for people whose consent you can prove. Addresses that already exist in a list are not changed, also unsubscribed or unconfirmed ones.

## Importing subscribers

A CSV file (comma, semicolon or tab) with the columns `email`, `firstname`, `lastname` and `gender` (an option of the form, or for example Frau, Herr, f or m). The addresses are active at once, so only import people who have given their consent. Addresses that already exist are skipped, also unsubscribed ones. Unsubscribed addresses that have already been deleted are no longer known to the module.

## Privacy notice

Visitors have to accept the privacy notice of the newsletter with a checkbox. The link in its label opens the text in a modal window in the design of the CSS framework set in FrontendForms (UIkit, Bootstrap, Bulma, Pico or none). Without JavaScript the text opens as a page.

The module comes with a sample text whose placeholders are filled from the module configuration, for example the periods after which data is deleted. You can write your own text with the same placeholders in the module configuration or choose a page instead. The sample text is no legal advice: have it checked before you use it.

| Placeholder | Content |
|---|---|
| `{operator}`, `{operatorsection}` | operator, without and with heading |
| `{contactemail}`, `{site}` | email address and domain |
| `{pendingdays}`, `{unsubscribeddays}` | days until the data is deleted |
| `{genderitem}`, `{nameitem}`, `{namedeletion}` | sentences about the salutation and the names, empty if the form does not ask for them |
| `{listitem}`, `{listrule}` | sentences about the chosen newsletters and their deletion, empty with one list |
| `{logrule}` | sentence about the server logs |
| `{privacyofficer}`, `{privacyofficersection}` | data protection officer, without and with heading |
| `{authority}`, `{authoritysection}` | data protection authority, without and with heading |

The operator, the data protection officer and the data protection authority come from the fields of this module. If a field is empty (also in the default language), the value of FrontendForms is used (*Data privacy settings* in its configuration). If both are empty, the section is left out. If the operator and the data protection officer are the same person, only the operator is shown. Enter at least the operator: a privacy notice has to name the controller.

`$modules->get('FrontendNewsletter')->getPrivacyContact('operator')` returns these texts (`operator`, `privacyofficer` or `authority`), not escaped.

With FrontendForms 3.4.0 or newer, web and email addresses in the notice are links on the website, and the email addresses are protected against spambots (`linkifyText()` of FrontendForms). With older versions they stay plain text. The PDF of a data protection request always contains the plain text.

Output the text on another page: `echo $modules->get('FrontendNewsletter')->renderPrivacyNotice();` Without the links, e.g. for an email: `renderPrivacyNotice(false)`

To change the modal window, copy a file from `templates/modal/` to `site/templates/FrontendNewsletter/modal/`.

## Translations

German translations are included: `RockLanguage/DE/` for the module RockLanguage, or `languages/de.csv` for *Setup > Languages > German > Import CSV*.

## API

```php
$newsletter = $modules->get('FrontendNewsletter');

// register an address, sends the confirmation email
$newsletter->subscribe(['email' => 'max@example.com', 'firstname' => 'Max']);

// for several lists: one email confirms all of them
$newsletter->subscribe(['email' => 'max@example.com'], [1, 3]);

// add somebody by hand, true: active at once without an email
$newsletter->addSubscriber(['email' => 'max@example.com'], [1], true);

// personal unsubscribe link of a subscription
$newsletter->getUnsubscribeUrl($subscriptionId);
```

Hookable methods: `render`, `subscribe`, `subscribeOptIn`, `addSubscriber`, `deleteList`, `confirmSubscription`, `unsubscribe`, `deleteExpired`, `sendConfirmationMail`, `sendWelcomeMail`, `createWelcomeMail`, `renderPrivacyNotice`, `renderPrivacyDialog`, `createNewsletterMail`, `sendTestNewsletter`, `startSending`, `scheduleSending`, `renderBrowserView`, `processQueue`, `sendNewsletterMail`, `runCron`, `importSubscribers`, `getUserData`, `getGenderOptions`, `getNotSpecifiedText`, `getSalutation`, `getPageTexts`, `getPageImages`, `renderPageImages`, `getPrivacyPlaceholders`, `getPrivacyRequestData`, `sendPrivacyReport`, `erasePrivacyData`, `checkNewsletter`, `checkLinks`.

## Data protection requests

*Setup > Newsletter > Data protection requests* (superusers, and users with the role `frontendnewsletter-manager` who also have the permission `fnl-privacy`): search an email address in all lists, also variants like `name+shop@example.com`, and

- **answer** (Art. 15 GDPR): PDF with the stored data and the privacy notice, JSON (Art. 20). Download them or send both by email; you can check and change the text of the email first.
- **delete** (Art. 17 GDPR): the data of the chosen newsletters. Only the anonymous numbers of the statistics stay.

The module does not store which newsletters a person has already received, so the answer cannot list them. Newsletters that are still waiting to be sent are listed. Every step is recorded in the log `frontendnewsletter` with a code instead of the email address.

Methods: `getPrivacyRequestData($email)`, `buildPrivacyReport($email)`, `buildPrivacyJson($email)`, `sendPrivacyReport($email)`, `erasePrivacyData($email)`.

The PDF embeds the font Liberation Sans (`assets/fonts`, SIL Open Font License).

## Data

The module stores the email address, the names and the salutation (if you ask for them), the language, the chosen lists and the times of registration, confirmation and unsubscription. It does not store IP addresses, only codes calculated from them, see [Protection of the form](#protection-of-the-form). Only active subscribers are stored permanently:

| Data | Deleted |
|---|---|
| Registration that was not confirmed | after 14 days |
| Names and salutation after unsubscribing | at once (unless another subscription exists) |
| Email address after unsubscribing | after 30 days |
| Codes against misuse of the form | after one hour (IP address) or 24 hours (mailbox) |

The periods for registrations and unsubscribed addresses can be changed in the module configuration (1 to 365 days), but not switched off. The cron job deletes the data once a day, without a cron job LazyCron does it on page views. After the deletion the module no longer knows that somebody unsubscribed. Uninstalling the module deletes all data.

## Tests

```
composer install
vendor/bin/phpunit
vendor/bin/phpunit -c phpunit-integration.xml
```

The integration tests restore the statistics at the end. They need a development installation of ProcessWire (see `tests/integrationtests/bootstrap.php`).

GitHub runs both suites with PHP 8.1 to 8.5 on a new ProcessWire installation with two languages (`.github/workflows/tests.yml`).

## License

MIT
