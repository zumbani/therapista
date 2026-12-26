# Architecture

## Which projects this follows

The brief asks for SpaDays and FunQuest to be inspected first. Neither repository was available to this work, so **their conventions could not be read or copied**. The public FunQuest site was looked at from the outside and uses Laravel, Inertia and Vue, and the same family of tools was chosen here. If you want exact alignment, compare `composer.json`, `package.json` and the deployment scripts before launch.

## Technology

| Part        | Choice                                                                     |
| ----------- | -------------------------------------------------------------------------- |
| Backend     | PHP 8.3, Laravel 13.49                                                     |
| Pages       | Inertia 3, Vue 3 and TypeScript, rendered on the server for public pages   |
| Styling     | Tailwind CSS 4, with Reka UI for accessible menus and dialogs              |
| Text editor | Tiptap 3, storing Markdown                                                 |
| Build       | Vite 8 through vite-plus. Wayfinder generates typed links.                 |
| Data        | MySQL 8. Redis for cache, sessions and queues.                             |
| Sign-in     | Laravel Fortify: passwords, two-factor codes, passkeys, email confirmation |
| Permissions | spatie/laravel-permission                                                  |
| Payments    | PayFast behind a `PaymentGateway` interface                                |
| Documents   | dompdf for invoices, openspout for Excel, intervention/image for photos    |
| Backups     | spatie/laravel-backup                                                      |

Exact versions are in `composer.lock` and `package-lock.json`.

## Where things live

```
app/Http/Controllers   thin: check access, call a service, return a page
app/Http/Requests      validation
app/Http/Presenters    turns models into what a page or the API may show
app/Policies           who may open which record
app/Services           all business rules
app/Admin              definitions of the lists administrators can edit
app/Enums              statuses, roles, permissions and plan features
resources/js/pages     one Vue file per screen
database/seeders/data  specialisations, places and medical schemes
deploy                 nginx, supervisor, cron, release and restore scripts
```

Routes are split by audience: `web.php` (public and client account), `therapist.php`, `admin.php`, `settings.php`, `api.php`.

## Decisions that shape the system

### 1. Disciplines are not specialisations

`disciplines` says what a person is qualified and registered as. `categories` says what they help with. A psychologist and a social worker can both choose Trauma, while each must supply the registration their own discipline requires. The two are separate search filters and separate landing pages.

`HonestProfessionalTitle` refuses a protected title, such as "psychologist", for someone who has not chosen that discipline.

### 2. Medical aid is recorded by scheme and by plan

For each scheme a practitioner chooses all plans, named plans, or "please confirm". A search by plan finds only practitioners who confirmed that plan or all plans. A search by scheme finds everyone who accepts the scheme and says which plans they confirmed. The disclaimer from the brief appears wherever medical aid does.

Schemes and administrators are separate tables: Discovery Health (Pty) Ltd administers schemes other than Discovery's own.

### 3. Consultation mode belongs to the service

Each service has one row per mode in `service_modes`, with its own fee and length. The booking engine takes a service, a mode and a place. An assessment offered only at a practice has no online slots, and the server refuses such a request even if the page is bypassed.

### Subscriptions

- What a plan allows is stored in the database and read through `SubscriptionEntitlementService`. Code asks "may this practitioner take bookings?", never "is this Premium?".
- PayFast stores the card and gives back a token. Therapista decides when to charge it. That makes grace periods, retries, plan changes and discounts ours to control.
- A charge with no clear answer is held as "processing" and shown on the health page. It is never retried blindly, since that could charge someone twice.
- Upgrades start at once and credit the unused days. Downgrades start at the end of the paid period.

### Search

`TherapistListingService` is the only code that writes the search columns on `therapists`. It runs when a profile, subscription or verification changes, and every ten minutes for "next available". Ranking never looks at what someone pays. Paid placement appears in its own strip, labelled "Featured", and must match the same search.

An online search ignores location, because the practitioner does not have to be nearby.

### Bookings

The practitioner's row is locked while a slot is checked and saved, so one slot cannot be sold twice. See [DATABASE_DESIGN.md](DATABASE_DESIGN.md#how-double-bookings-are-prevented).

Guests can book. Their confirmation email holds a signed link for changing or cancelling, and the booking joins their account if they register later with the same confirmed address.

### Administration

Simple lists (specialisations, languages, places, schemes, guides, pages) share one engine. Each is described once in `App\Admin\ResourceRegistry`, which gives it a table, a form, validation, permissions and audit entries. Anything with consequences, such as verification, billing and privacy, has its own screen.

### Website content

Staff with the "manage content" permission change the public site without a developer. How to do it is in [WEBSITE_EDITING.md](WEBSITE_EDITING.md).

- `config/content.php` lists every section and field of the built-in pages with its original wording. The same list draws the editor, checks what is saved and is the fallback. To make another text editable, add it there and read it in the page with `useContent`.
- `SiteContent` serves the published wording from the cache. A draft appears only at `?preview=1`, and only to staff who manage content.
- Pages, guides, questions and landing text are ordinary lists in `ResourceRegistry`. Changing an address leaves a redirect behind.
- `MediaLibrary` holds public pictures, video and documents. It is separate from `DocumentVault`, which holds practitioners' private documents.
- Page and guide text is Markdown, and raw HTML is removed. The media library's videos are the one thing turned into a player.

### Knowledge Hub

Practitioners' articles live at `/articles`. Therapista's own guides stay at `/resources` in `blog_posts`, and the two share nothing but the look.

- `ArticleWriter` is the only code that changes what an article says. Everything the editor works on is one array, the "document", which is also what versions and waiting changes hold. Each save names the version it started from, and a save from an older one is refused with 409.
- `ArticleWorkflow` is the only code that changes the status. It locks the row, checks the step, and writes the history, the audit entry and the notification.
- Changes to a published article wait in `articles.pending` with their own `pending_status`. Readers see the approved text until an editor approves the changes.
- `ArticleChecks` says what is missing, which stops a submission, and what looks doubtful, which only warns.
- Article text is HTML, unlike the rest of the site. `ArticleHtml::clean()` allows only what the editor can make, and pictures only from the author's own library or Therapista's. It runs on every save.
- `ArticlePolicy` decides who may do what. Nobody can review, publish or feature their own article. The package must include `Feature::Articles`, and submitting needs a verified profile.
- `KnowledgePresenter` is the only route to a public page. The author's name, title and credentials always come from the profile.
- `/articles/{slug}` looks for a category, then an article, then a redirect. `ArticleWriter::isTaken()` keeps the addresses apart.
- `ArticleCache` keeps the public lists for a short time and is emptied by every change readers can see.
- `articles:publish-scheduled` runs every minute. Reading figures go through the queue (`RecordArticleEvent`), so both the scheduler and a worker must run.
- `ArticleDemoSeeder` adds example articles to a local copy, after `DemoSeeder`.

### Formatted text

Every text box is `AreaField`, which loads the Tiptap editor (`RichEditor`) when it comes into view and is an ordinary text box until then. It offers bold, italic, lists and links. Guides add headings, and website pages add media. The value is stored as Markdown, so text written before the editor existed still works.

- `RichText.vue` shows it by building elements one by one. It never inserts HTML. Text from visitors is shown with `no-links`.
- `App\Support\RichText::plain()` and `plainText()` give the words alone, for emails, search engines, cards and checks. Use them wherever formatting cannot be shown.
- Descriptions for search engines are marked `plain` and keep an ordinary box.

### Time and money

Times are stored in UTC and formatted on the server for `Africa/Johannesburg`. Money is stored in cents.

## Queued and scheduled work

Notifications, calendar changes and payment notifications go through the Redis queue. All jobs share one queue, which is enough at launch size.

Photos are resized during the upload, not in the queue as the brief suggests, so the practitioner sees the result immediately. Daily statistics are counted as they happen, so there is no separate aggregation job.

| When             | What                                                                   |
| ---------------- | ---------------------------------------------------------------------- |
| Every 5 minutes  | Heartbeats for the scheduler and the queue                             |
| Every 10 minutes | Appointment reminders, closing past appointments, next available times |
| Every 15 minutes | Google Calendar import                                                 |
| Hourly           | Renewals, payment retries and grace periods; health check              |
| 01:00 to 01:30   | Backups                                                                |
| 02:30            | Registration reminders, expired verifications, data retention          |

## Research

Read on 25 December 2026 unless noted.

| Topic                            | Source                                                                                                                                    |
| -------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| Registered medical schemes       | Council for Medical Schemes, Annual Report 2025/26                                                                                        |
| Scheme plans                     | 2026 guides. The address is stored with each scheme.                                                                                      |
| Crisis numbers                   | sadag.org                                                                                                                                 |
| Privacy                          | Protection of Personal Information Act and its regulations as amended in April 2025                                                       |
| Soulvyns                         | Home page. Free listing, enhanced from R150 a month, full platform R500 a month with payments and video. Filters by medical aid and cost. |
| TherapyRoute                     | Home page. Filters for issue, profession, client group and language. Results favour verified and nearby.                                  |
| Therapist Directory South Africa | Home page. 75 categories and featured adverts.                                                                                            |

Only home pages of these three were read, and the international platforms named in the brief were not reviewed. No text, images or branding were copied.

Therapista differs by filtering on the exact plan and by booking by service and mode.
