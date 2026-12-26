# Development progress

Position on 25 December 2026. All twenty stages of the brief have code. None has run in production.

## Read this first

What has **not** been proven:

- A complete PayFast payment. The sandbox accepted the checkout and the signature on token charges, but its notification could not reach a development machine. The handling is covered by tests with simulated notifications.
- Google Calendar, SMS, Turnstile, virus scanning and real email delivery. They need accounts.
- Installation on a real server.
- Use on real phones and with a real screen reader. Phone sizes were checked in a desktop browser.

What people must review:

- Terms, privacy and other legal pages are drafts.
- The six guides have not been reviewed by a clinician.
- The licence and conditions for article authors, on the Contribute page, are a draft.
- Coordinates of towns are approximate.
- Names and web addresses of CCSA, COMENSA and AHPCSA, and the HPCSA register address, were not checked against a source.
- Emergency numbers 10111, 10177 and 112 were entered from general knowledge. The SADAG numbers were checked.
- Medical scheme plans are listed for the main schemes only. Others are searchable by scheme, and administrators can add plans.
- PayFast's notification addresses. See [SECURITY.md](SECURITY.md#payments).

## Testing summary

| Check                           | Result                                                                                                          |
| ------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| Automated tests                 | 163 passed, on MySQL                                                                                            |
| PHP static analysis, level 7    | No errors                                                                                                       |
| TypeScript, lint and formatting | No errors                                                                                                       |
| Concurrent booking              | Six processes tried to book one slot. One succeeded and five were refused.                                      |
| Browser                         | About 60 screens at desktop and phone width with axe (WCAG 2.2 AA rules). Problems found were fixed.            |
| By hand in a browser            | Search, medical aid plan search, booking, change of booking, subscription checkout up to PayFast's payment page |
| Server rendering                | Home, search and medical aid pages arrive as complete HTML                                                      |
| Release script                  | Two releases in a test folder                                                                                   |
| Backup                          | Encrypted, verified and restored                                                                                |

Automated accessibility checks find only part of the problems people meet.

## Stages

New dependencies are listed where a stage first needed them. Tests are in `tests/Feature`.

| Stage                | Built                                                                                                  | Main files                                                                | Tables                                        | Tests                                     | Limits and open points                             |
| -------------------- | ------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------- | --------------------------------------------- | ----------------------------------------- | -------------------------------------------------- |
| 1. Foundation        | Laravel, Inertia, Vue, sign-in, two-factor, passkeys                                                   | `bootstrap/app.php`, `vite.config.ts`, `resources/js/layouts`             | users, passkeys, sessions                     | `Auth`, `Settings`                        | SpaDays and FunQuest code not available            |
| 2. Subscriptions     | Plans, features, coupons, renewals, retries, grace, upgrades, invoices. Added dompdf.                  | `Services/Billing`, `SubscriptionEntitlementService`                      | subscriptions and eleven others               | `BillingTest`                             | One real payment outstanding                       |
| 3. Roles             | Six roles, 17 permissions. Added laravel-permission.                                                   | `Enums/Role`, `Enums/Permission`, `Policies`                              | roles, permissions                            | `SecurityRulesTest`                       | The practice role is reserved                      |
| 4. Registration      | Guided setup with saved progress. Added intervention/image.                                            | `Therapist/SetupController`, `pages/therapist/setup`                      | therapists, qualifications, registrations     | `OnboardingTest`                          |                                                    |
| 5. Specialisations   | 76 specialisations, 18 disciplines, merging, search words                                              | `seeders/data/taxonomy.php`, `MergeService`                               | categories, disciplines                       | `SearchTest`                              |                                                    |
| 6. Marketplace       | Home, search, filters, sorting, map links                                                              | `Services/Search`, `pages/marketplace`                                    | cities, suburbs, search columns               | `SearchTest`, `PagesTest`                 |                                                    |
| 7. Medical aid       | 71 schemes, plan-level acceptance and search                                                           | `seeders/data/medical.php`                                                | medical_schemes, plans                        | `SearchTest`                              | Plans need a yearly review                         |
| 8. Profiles          | Full public profile, photos, structured data                                                           | `Marketplace/TherapistController`, `TherapistPresenter`                   | therapist_*                                   | `PagesTest`                               |                                                    |
| 9. Enquiries         | Form, inbox with read and unread for both sides, emailed replies, statuses, private notes, spam checks | `EnquiryService`, `components/enquiries`                                  | enquiries, enquiry_messages                   | `EnquiryInboxTest`                        |                                                    |
| 10. Calendar         | Slots of any length, by mode and place, blocked slots and days, holidays, Google                       | `AvailabilityService`, `SlotCalendar`, `Services/Calendar`                | working_hours, calendar_blocks                | `CalendarTest`, `BookingTest`             | Google not tested live                             |
| 11. Bookings         | Booking, approval, rescheduling, cancelling, reminders, waiting list                                   | `BookingService`                                                          | bookings                                      | `BookingTest`, `BookingConcurrencyTest`   |                                                    |
| 12. Verification     | Private documents, review, expiry, badge                                                               | `VerificationService`, `DocumentVault`                                    | verifications, documents                      | `OnboardingTest`, `SecurityRulesTest`     | Staff check the councils' registers by hand        |
| 13. Administration   | Dashboard, all lists, reports, CSV and Excel, audit log. Added openspout.                              | `app/Admin`, `Controllers/Admin`                                          | audit_logs, system_settings                   | `PagesTest`, `SecurityRulesTest`          |                                                    |
| 13b. Website content | Page wording, section order, menus, notices, media library, drafts, scheduling, versions               | `config/content.php`, `SiteContent`, `MediaLibrary`, `components/content` | site_contents, content_revisions, media_files | `WebsiteTest`                             | Email wording, form labels and layout stay in code |
| 14. Extra features   | Saved, compare, guided search, reviews, featured, analytics, recently viewed                           | `DiscoveryController`, `ReviewService`                                    | reviews, favourites                           | `PagesTest`                               | Newsletter sending not built                       |
| 15. SEO              | Landing pages for places, specialities, disciplines and schemes. Sitemap, robots, guides.              | `SeoService`, `SitemapController`                                         | seo_landing_pages, blog_posts                 | `PagesTest`, `LinksTest`                  | Thin pages stay out of the index                   |
| 16. Security         | Headers, encryption, consent, data requests, retention                                                 | `SecurityHeaders`, `PrivacyService`                                       | consent_records, data_subject_requests        | `SecurityRulesTest`                       | Attorney review                                    |
| 17. Database         | 105 tables with keys and indexes                                                                       | `database/migrations`                                                     | all                                           | Every test runs on MySQL                  |                                                    |
| 18. Interface        | Phone, desktop, light and dark                                                                         | `resources/js`, `resources/css/app.css`                                   | none                                          | `LinksTest` finds links that lead nowhere |                                                    |
| 19. Testing          | See above                                                                                              | `tests`, `.github/workflows/tests.yml`                                    | none                                          |                                           | No automated browser tests in the project          |
| 20. Deployment       | Server files, release and restore scripts. Added laravel-backup.                                       | `deploy`, `docs/DEPLOYMENT.md`                                            | none                                          | Release and restore tried locally         | Real server outstanding                            |

The files changed by each step are in the git history, which has one commit for each group of stages.

## Next

Launch preparation, in [IMPLEMENTATION_ROADMAP.md](IMPLEMENTATION_ROADMAP.md).
