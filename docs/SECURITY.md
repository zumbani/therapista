# Security and privacy

This describes what is built, what someone must still do, and what to do when something goes wrong. It is not legal advice.

## Accounts

- Passwords are hashed with bcrypt. In production they need at least 12 characters and are checked against known leaks.
- Staff must use two-factor authentication before the administration area opens. Practitioners and clients may use two-factor codes or passkeys.
- Email addresses must be confirmed before an account can be used.
- Sign-in allows five attempts a minute for each address and account.
- Suspended accounts are signed out on their next request.

Create the first administrator with `php artisan therapista:admin`. No default account exists.

## Who can do what

| Role                       | Access                                                                               |
| -------------------------- | ------------------------------------------------------------------------------------ |
| Administrator              | Everything                                                                           |
| Verification administrator | Practitioner profiles and verification documents                                     |
| Support administrator      | Accounts, bookings and support messages. No documents, payments changes or settings. |
| Practitioner               | Their own profile, enquiries, bookings and invoices                                  |
| Client                     | Their own bookings, enquiries and saved practitioners                                |

Permissions are checked on the server for each request. Policies stop one practitioner from opening another's records, and tests cover this.

### Signing in as a therapist

Administrators can work in a therapist's own area from **Admin, Therapists**, for example to correct a profile. Only the Administrator role has the `impersonate therapists` permission. `App\Services\Impersonation` and two middleware classes do the work.

- A reason is required, and it ends by itself after an hour. The administrator's rights are checked again on every request. No password or login of the therapist is used.
- Client messages, reasons that clients give and the therapist's private notes are not sent to the page. Opening an enquiry does not mark it as read. Names and contact details of clients are visible, as they are in the booking screens. A new page that shows client messages must check `hidesClientMessages()`.
- Refused: answering or changing enquiries, answering reviews, paying for or changing the package, connecting a Google Calendar, and everything under Settings (password, two-factor, email address, data export, deleting the account). A new page behind a login outside the practice area starts out refused. See `LimitImpersonation`.
- The audit log records the start with its reason, every change, every client page opened and the end. Entries name the administrator and the therapist.

## Personal information

| Information                                                                                                                           | Protection                                                                                                                           |
| ------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| Names, email addresses and telephone numbers of clients, account holders and staff                                                    | Encrypted in the database                                                                                                            |
| Enquiries, booking messages, practitioner notes, cancellation reasons, support and privacy requests, reviews, dashboard notifications | Encrypted in the database                                                                                                            |
| Practitioners' telephone numbers, street addresses, membership numbers and verification notes                                         | Encrypted in the database, and shown on a profile only where the practitioner chose that                                             |
| Invoice names and addresses, internet addresses, the audit log's details                                                              | Encrypted in the database                                                                                                            |
| Calendar and payment tokens, payment notifications                                                                                    | Encrypted in the database                                                                                                            |
| Verification documents                                                                                                                | Files are encrypted on a private disk with random names. Every view is recorded.                                                     |
| Sessions, cookies and waiting emails                                                                                                  | Encrypted                                                                                                                            |
| Pages kept in the browser's history                                                                                                   | Encrypted in the browser. Signing out throws the key away.                                                                           |
| Backups                                                                                                                               | Encrypted archives, once `BACKUP_ARCHIVE_PASSWORD` is set                                                                            |
| Log files                                                                                                                             | Email addresses and telephone numbers are replaced with `[email]` and `[phone]`. Web server logs leave out everything after the `?`. |
| Passwords                                                                                                                             | Hashed. Nobody can read them.                                                                                                        |
| Card details                                                                                                                          | Never reach Therapista. PayFast holds them.                                                                                          |

Encryption is AES-256 with `APP_KEY`. Everything travels over HTTPS, and email is only handed to a mail server that accepts an encrypted connection. **Admin, Health** has an Encryption check that names any setting that would leave information readable.

### What stays readable, and why

- **Published profiles**: display name, title, biography, photo, qualifications, registration number, area, fees and medical aid. Visitors read and search them.
- **What the system has to sort and count by**: appointment times, service, status, amounts and dates. They are linked to a numbered account, not to a name.
- **An open page or a sent email**. The site has to decrypt information to show it to someone who is allowed to see it. Someone who controls the running server, and so has `APP_KEY`, can do the same. Email leaves our control once it is delivered, which is why client messages are never put in one.

### How it works in the code

Models with private columns use `HasPersonalData` and list those columns as `encrypted` in `$casts`. A database cannot search encrypted text, so:

- `where('email', ...)` finds an exact address through `email_hash`, a keyed fingerprint. It cannot be reversed without the key.
- Any other search or sort on an encrypted column throws an error instead of quietly finding nothing. Staff searches use `idsContaining()`, which decrypts the newest 10,000 rows.
- `PersonalDataTest` fails when a new column looks personal and is not encrypted.

A message to a therapist can reveal someone's health. For that reason messages are left out of emails, calendar entries, logs and exports, and administrators cannot read them in the booking screens. Forms ask clients not to include detailed medical information.

### The key

**Losing `APP_KEY` loses this information for good**, including names, sign-in addresses and documents. Keep a copy in a password manager, separate from the backups. Anyone who has both a backup and the key can read everything.

To change the key:

1. Make a backup.
2. Set the new `APP_KEY` and put the old one in `APP_PREVIOUS_KEYS`. The site keeps working.
3. Run `php artisan optimize`, reload PHP and restart the workers.
4. Run `php artisan privacy:encrypt`. When it succeeds, remove `APP_PREVIOUS_KEYS` and repeat step 3.

Everyone is signed out and links in emails that were already sent stop working when the old key is removed.

## The web application

- A content security policy allows scripts only from the site itself and Turnstile.
- Forms have CSRF protection. The PayFast address is the one exception, with its own checks.
- The media library is public and takes only JPG, PNG, WebP, MP4, WebM, PDF, Word, Excel and PowerPoint files. The content must match the name. It never holds verification documents.
- Links in menus and buttons must lead to a page on the site, a library file or a full web address. Script addresses are refused.
- Uploads are checked by content, limited in size, renamed and optionally scanned. Photos are re-encoded, which removes hidden location data.
- Public forms have rate limits, a hidden field and a timing check. Turnstile is optional.
- Exported spreadsheets neutralise cells that would run as formulas.
- Sensitive actions by staff are recorded in the audit log.

### Articles by practitioners

- Article text is cleaned on the server at every save. Scripts, styles, outside pictures and frames are removed, and only YouTube and Vimeo videos by their id can be shown.
- Drafts, comments, versions and statistics are open only to the author and to staff who manage content. Nobody decides about their own article.
- Authors see totals, never who read an article. A reader is a fingerprint of the session that changes every day and is deleted after 90 days.
- Reports from readers go to the editors. The author is not told who sent one.

## Payments

A notification must come from a PayFast address, carry a valid signature and name our merchant number. The job then asks PayFast to confirm it and compares the amount. Each is stored once, so repeats do nothing. Returning to the "thank you" page never activates a subscription.

The PayFast address ranges in `config/therapista.php` **could not be confirmed against PayFast's documentation**. Compare them before launch. Set `PAYFAST_IP_RANGES` if they differ. Refused notifications appear in the audit log as `payfast.notification_refused`.

## POPIA

| Requirement                      | What exists                                                                                               | What you must do                                                                |
| -------------------------------- | --------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| Information Officer              | Name and address in Settings, shown in the privacy policy                                                 | Appoint one and register with the Information Regulator                         |
| Consent                          | Recorded with purpose, version and time                                                                   | Update `terms_version` when the text changes                                    |
| Access and correction            | People download their data or send a request. Staff see the due date.                                     | Answer within 30 days                                                           |
| Deletion                         | Accounts are anonymised. Invoices and bookings are kept without contact details where the law needs them. | Decide with a lawyer how long to keep them                                      |
| Retention                        | Enquiries are deleted after 24 months and booking messages after 12, set in Settings                      | Confirm the periods                                                             |
| Operators                        | Listed in the privacy policy                                                                              | Sign agreements with PayFast, the host, and the email, SMS and backup providers |
| Information outside South Africa | Mentioned in the privacy policy                                                                           | Check where each provider stores data                                           |

The terms, privacy policy and other legal pages are **drafts written for this project. An attorney must review them before launch.**

## If personal information may have leaked

1. **Contain it.** Suspend the account or take the feature offline. `php artisan down` closes the site. Do not delete anything.
2. **Keep evidence.** Copy the nginx logs, `storage/logs` and an export of the audit log somewhere safe. Write down times and what you did.
3. **Close the hole.** Change exposed passwords and keys. Clear all sessions with `redis-cli -n 0 FLUSHDB` if sign-ins may be stolen. This also empties waiting queue jobs, so stop the workers and let them finish first.
4. **Work out who is affected** and which information was involved. Treat messages to therapists as health information.
5. **Notify.** POPIA section 22 requires notice to the Information Regulator and the people affected as soon as reasonably possible. The Information Officer decides, with legal advice.
6. **Tell people plainly** what happened, what was exposed, what you have done and what they should do.
7. **Review it** within two weeks and record what will change.

## Regular work

| How often     | What                                                                       |
| ------------- | -------------------------------------------------------------------------- |
| Weekly        | Read failed jobs, refused notifications and staff actions in the audit log |
| Monthly       | `composer audit` and `npm audit`, server updates, a restore test           |
| Every quarter | Remove staff who no longer need access                                     |
| Every January | Review medical schemes and plans                                           |

## Reporting a problem

Use the contact address on the site. Do not open a public GitHub issue about a security problem.
