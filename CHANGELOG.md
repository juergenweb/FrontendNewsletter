# Changelog

## 1.2.0

### Added
- Setting for the minimum time until the registration form is sent. The default is 3 seconds, before that the value of FrontendForms applied. Leave the field empty to use that value again.

## 1.1.0

### Added
- Role `frontendnewsletter-manager`: only superusers and users with this role have access to the newsletters in the admin. The module creates the role on install and update and deletes it on uninstall.

### Changed
- The permission `frontend-newsletter` in another role is not enough any more. After the update a note names the roles that lose access.

## 1.0.2

Security update. The first visit of a superuser in the admin adds a new table to the database.

### Added
- Limits for the registration form: 20 registrations per hour from the same IP address (new setting) and 5 confirmation emails per day to the same mailbox, also with variants of the address. Only codes calculated from the addresses are stored, for 24 hours at most. The sample privacy notice mentions them: please add this to an own text.
- Warning for superusers if `$config->httpHosts` is empty.

### Changed
- Names with a web address are refused.
- The form is not filled in with the data of logged-in users on pages that ProcessWire caches for them.
- The answer of the form takes as long for known addresses as for new ones.
- Confirmation links end exactly with the period of the module configuration, also if the daily deletion has not run yet.
- The list of newsletters shows the title of a linked page only to users who may see the page.
- Links "Change your data" that do not work are written to the log at most 20 times per day.

## 1.0.1

### Changed
- The forms check salutation, language and newsletters with the validators `in` and `subset` of FrontendForms: a value that the form does not offer now leads to an error message instead of being ignored.
- The module configuration does not save wrong values any more: key of the webcron URL, color of the button, pages that visitors cannot open for the links in the emails, empty numbers for the batches. The setting keeps its value.
- The module configuration warns of unknown placeholders in own texts, of a privacy page that is not public and of a missing operator in the privacy notice.

## 1.0.0

First release.

- **Registration:** form based on FrontendForms with double opt-in, salutation and names (also from fields of the user template), several lists, and a checkbox for other forms such as FrontendPrizeDraw.
- **Newsletters:** editor with texts and images of a linked page, own images, buttons, snippets, translations, preview and test email.
- **Sending:** check before the sending, at once or at a planned time, in batches by cron job, webcron URL or LazyCron, with progress, stop and continue.
- **Subscribers:** search, filter, add by hand, delete, CSV import and export. Personal links to change the data, to unsubscribe (also with one click) and to view the newsletter in the browser.
- **Emails:** HTML templates of FrontendForms, confirmation email and optional welcome email.
- **Data protection:** automatic deletion of data that is no longer needed, privacy notice with sample text and placeholders, access to and deletion of the data of a person on request.
- **Statistics:** anonymous numbers with charts, without tracking of openings and clicks.
- **Languages:** all texts per language, German translation included.
