# Contao Submissions

## Features

- Organize form submissions in archives.
- Send double opt-in emails with Notification Center.
- Export submissions as CSV.
- Support for [Contao Fieldset Duplication](https://packagist.org/packages/inspiredminds/contao-fieldset-duplication) - store data as blob for row wizard or other multi row backend widgets

## Installation

```bash
composer require heimrichhannot/contao-submissions
```

Update the database in the Contao Manager or run `php vendor/bin/contao-console contao:migrate`.

## Save submissions

1. Under **Submissions**, create an archive and select its fields.
2. In the form generator, choose the submission form type or enable **Store as submission** if available.
3. Select the archive.

Extra fields are saved automatically under **Additional form data**.
Anyone who can view the submission can see them.

For CSV export, enable **Allow export** in the archive and click **Export (CSV)** in the submission list.
Each extra field gets its own column.

## Double opt-in

1. Add a required email field named `email` to the form.
2. In Notification Center, create a **Submissions: Opt-In Request** notification.
   Use `##email##` as the recipient and include `##optin_url##` in the message.
3. In the form settings, check **Activate double opt-in** and select the notification.

You can also choose a redirect page and a checkbox to set on confirmation, such as `published`.

### Link validity

On Contao 5.6.9 or later, set **Opt-in link validity (days)** on each form.
Enter `7` for one week or leave `0` for 24 hours. Changes apply only to new links.
Earlier Contao versions always use 24 hours.

### Notification tokens

- `##optin_token##` gives you the token alone for a custom confirmation link.
- For a field named `topic`, use `##form_topic##` for its value and `##formlabel_topic##` for its label.
- Use `##raw_data##` for all fields or `##raw_data_filled##` to skip empty fields.
- Use `##form_attachment_<name>##` for an uploaded file.

## Development

- Add custom fields to [`tl_submission`](contao/dca/tl_submission.php). The names `additionalData` and `additionalDataMeta` are reserved.
- Set `eval.noSubmissionField` to `true` to hide a field from the archive settings.
- Listen to [`SubmissionsBeforeSendConfirmationNotificationEvent`](src/Event/SubmissionsBeforeSendConfirmationNotificationEvent.php) to customize confirmation emails.
- Run `composer test`. For database tests, set `SUBMISSIONS_TEST_DATABASE_URL` to a MariaDB or MySQL URL.
