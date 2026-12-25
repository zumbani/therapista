# Implementation roadmap

## Built for launch

The brief splits features over three releases. Everything in the first two was built, because the first release's screens and data depend on much of the second. What is switched on is your choice: plan features are changed under Admin, Plans, and Google Calendar and SMS stay hidden until their keys are entered.

| Release in the brief                                                                                                                   | State                                                     |
| -------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------- |
| First: registration, both plans, profiles, taxonomy, search, medical aid, enquiries, verification, calendars, bookings, administration | Built                                                     |
| Second: client accounts, saved practitioners, comparison, Google Calendar, analytics, reviews, waiting lists, featured listings        | Built. Google Calendar is untested against Google itself. |
| Third: practices, several practitioners, receptionists, more integrations, mobile API                                                  | Not built. See below.                                     |

## Before launch

In order, because the later items depend on the earlier ones:

1. Choose a server and set up staging with [DEPLOYMENT.md](DEPLOYMENT.md).
2. Open the PayFast merchant account with tokenization, and complete one real payment.
3. Have an attorney review the legal pages, and register the Information Officer.
4. Apply for Google's review of the calendar connection. The site can launch without it.
5. Invite practitioners and verify them before advertising to clients. An empty directory is the largest risk to the launch.
6. Work through the launch checklist.

## First three months

| Work                                                      | Why                                                                                                                   |
| --------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| Watch the search report under Admin, Reports              | Shows which places and specialities to recruit for                                                                    |
| Update scheme plans in January                            | Plans change every year                                                                                               |
| Exercise the failed payment path with real declined cards | Bank behaviour differs from the sandbox                                                                               |
| Decide on a free tier                                     | Soulvyns offers a free listing, so R99 for Basic may meet resistance. Free months can already be given with a coupon. |
| Send the newsletter                                       | Subscribers are collected and can be exported. Sending is not built.                                                  |

## Third release

| Feature           | What exists                                              | What is needed                                                        |
| ----------------- | -------------------------------------------------------- | --------------------------------------------------------------------- |
| Practice accounts | Tables, a role and an inactive plan                      | Invitations, a shared calendar, screens, billing for several people   |
| Receptionists     | The same tables hold a role for each member              | Permissions limited to calendar and bookings, without client messages |
| Mobile app        | Public read-only API                                     | Sign-in tokens and booking endpoints                                  |
| More calendars    | One integration with a clear boundary                    | Outlook, then Apple by CalDAV                                         |
| Matching          | Three-step guided search using declared information only | Better ranking from outcomes, only with consent and care              |
| Other languages   | English text in the pages                                | Translation files. Start with Afrikaans and isiZulu.                  |

## When it grows

| Sign                                                         | Response                                                             |
| ------------------------------------------------------------ | -------------------------------------------------------------------- |
| Name searches slow down, beyond roughly 20,000 practitioners | A search engine such as Meilisearch, inside `TherapistSearchService` |
| Reminders arrive late                                        | A separate queue for payments and reminders                          |
| More than one web server                                     | Uploads on S3, shared Redis, and the scheduler on one server only    |
