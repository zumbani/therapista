# Database design

MySQL 8, InnoDB, `utf8mb4`. 102 tables, built only through the migrations in `database/migrations`.
The lists below were read from the migrated database on 25 December 2026.

## Rules that hold everywhere

- Money is integer cents (`*_cents`). Rand amounts are never stored as decimals.
- Times are UTC. Working hours are local times in `Africa/Johannesburg`, which has no daylight saving.
- Records with legal or financial weight use `restrict`, so a practitioner with bookings or payments cannot be deleted by accident. Lists a practitioner owns use `cascade`.
- Client messages, enquiry notes, calendar tokens, payment tokens and stored payment notifications are encrypted with the application key. They cannot be searched in SQL.
- Reference data is retired with `is_active`, or merged with `merged_into_id`, rather than deleted.

## Main relationships

Lookup and history tables are left out here and listed in the tables below.

```mermaid
erDiagram
    users ||--o| therapists : "user_id"
    disciplines ||--o{ therapist_disciplines : "discipline_id"
    therapists ||--o{ therapist_disciplines : "therapist_id"
    categories ||--o{ therapist_category : "category_id"
    therapists ||--o{ therapist_category : "therapist_id"
    categories ||--o{ categories : "merged_into_id"
    categories ||--o{ categories : "parent_id"
    disciplines ||--o{ professional_registrations : "discipline_id"
    professional_authorities ||--o{ professional_registrations : "professional_authority_id"
    therapists ||--o{ professional_registrations : "therapist_id"
    users ||--o{ therapist_verifications : "reviewer_id"
    therapists ||--o{ therapist_verifications : "therapist_id"
    therapists ||--o{ therapist_services : "therapist_id"
    therapist_services ||--o{ service_modes : "therapist_service_id"
    practice_locations ||--o{ service_locations : "practice_location_id"
    therapist_services ||--o{ service_locations : "therapist_service_id"
    cities ||--o{ practice_locations : "city_id"
    provinces ||--o{ practice_locations : "province_id"
    therapists ||--o{ practice_locations : "therapist_id"
    provinces ||--o{ cities : "province_id"
    medical_schemes ||--o{ therapist_medical_schemes : "medical_scheme_id"
    therapists ||--o{ therapist_medical_schemes : "therapist_id"
    medical_schemes ||--o{ medical_schemes : "merged_into_id"
    medical_schemes ||--o{ medical_scheme_plans : "medical_scheme_id"
    medical_scheme_plans ||--o{ therapist_medical_scheme_plans : "medical_scheme_plan_id"
    therapist_medical_schemes ||--o{ therapist_medical_scheme_plans : "therapist_medical_scheme_id"
    subscription_plans ||--o{ subscriptions : "pending_plan_id"
    subscription_plans ||--o{ subscriptions : "subscription_plan_id"
    therapists ||--o| subscriptions : "therapist_id"
    subscription_features ||--o{ subscription_plan_features : "subscription_feature_id"
    subscription_plans ||--o{ subscription_plan_features : "subscription_plan_id"
    subscriptions ||--o{ subscription_payments : "subscription_id"
    subscription_plans ||--o{ subscription_payments : "subscription_plan_id"
    therapists ||--o{ subscription_payments : "therapist_id"
    subscription_payments ||--o| invoices : "subscription_payment_id"
    therapists ||--o{ invoices : "therapist_id"
    practice_locations ||--o{ bookings : "practice_location_id"
    therapists ||--o{ bookings : "therapist_id"
    therapist_services ||--o{ bookings : "therapist_service_id"
    users ||--o{ bookings : "user_id"
    practice_locations ||--o{ therapist_working_hours : "practice_location_id"
    therapists ||--o{ therapist_working_hours : "therapist_id"
    practice_locations ||--o{ enquiries : "practice_location_id"
    therapists ||--o{ enquiries : "therapist_id"
    users ||--o{ enquiries : "user_id"
    bookings ||--o| therapist_reviews : "booking_id"
    users ||--o{ therapist_reviews : "moderated_by"
    therapists ||--o{ therapist_reviews : "therapist_id"
    users ||--o{ therapist_reviews : "user_id"
```

## Tables

### Accounts and access

One `users` row per login. Staff, practitioners and clients are told apart by role and `account_type`.

| Table | Columns | Points to | Unique |
|---|---|---|---|
| `users` | name, first_name, last_name, email, phone, account_type, status, email_verified_at, password, two_factor_secret, two_factor_recovery_codes, two_factor_confirmed_at, remember_token, last_login_at, deleted_at | none | email |
| `roles` | name, guard_name | none | name + guard_name |
| `permissions` | name, guard_name | none | name + guard_name |
| `model_has_roles` | role_id, model_type, model_id | `roles` (cascade) | none |
| `model_has_permissions` | permission_id, model_type, model_id | `permissions` (cascade) | none |
| `role_has_permissions` | permission_id, role_id | `permissions` (cascade), `roles` (cascade) | none |
| `passkeys` | user_id, name, credential_id, credential, last_used_at | `users` (cascade) | credential_id |
| `password_reset_tokens` | email, token | none | none |
| `sessions` | user_id, ip_address, user_agent, payload, last_activity | none | none |
| `notifications` | type, notifiable_type, notifiable_id, data, read_at | none | none |
| `notification_preferences` | user_id, topic, channel, enabled | `users` (cascade) | user_id + topic + channel |
| `consent_records` | user_id, email, purpose, document_version, granted, ip_address | `users` (set null) | none |

### Professional classification

Decision 1: a **discipline** is what someone is qualified and registered as. A **specialisation** (`categories`) is what they help with. They never share a table, and `discipline_authority` says which council a discipline must register with.

| Table | Columns | Points to | Unique |
|---|---|---|---|
| `disciplines` | name, plural_name, slug, group, description, is_protected_title, requires_registration, sort_order, is_active | none | name, slug |
| `professional_authorities` | name, abbreviation, is_statutory, website, register_url, number_hint, is_active | none | abbreviation, name |
| `discipline_authority` | discipline_id, professional_authority_id, is_required | `disciplines` (cascade), `professional_authorities` (cascade) | discipline_id + professional_authority_id |
| `categories` | parent_id, merged_into_id, name, slug, description, icon, image_path, sort_order, is_active, is_searchable, is_popular, seo_title, seo_description, landing_content | `categories` (set null), `categories` (set null) | name, slug |
| `category_types` | key, name, description, sort_order | none | key |
| `category_category_type` | category_id, category_type_id | `categories` (cascade), `category_types` (cascade) | category_id + category_type_id |
| `category_faqs` | category_id, question, answer, sort_order | `categories` (cascade) | none |
| `client_populations` | name, slug, kind, age_range, sort_order | none | name, slug |
| `languages` | name, slug, is_official, sort_order | none | name, slug |

### Practitioners

`therapists` holds the public profile. The columns from `is_listed` to `listing_refreshed_at` are a search summary that only `TherapistListingService` writes.

| Table | Columns | Points to | Unique |
|---|---|---|---|
| `therapists` | user_id, practice_id, slug, display_name, professional_title, short_intro, biography, philosophy, treatment_approach, online_session_details, payment_arrangements, gender, years_experience, website, telephone, whatsapp, show_telephone, show_whatsapp, photo_path, cover_path, client_status, medical_aid_acceptance, medical_aid_updated_at, status, verification_status, verified_at, verification_expires_on, onboarding_step, onboarding_completed_at, published_at, is_listed, offers_online, offers_in_person, can_book, min_fee_cents, max_fee_cents, profile_score, next_available_at, listing_refreshed_at, deleted_at | `practices` (set null), `users` (restrict) | slug, user_id |
| `therapist_disciplines` | therapist_id, discipline_id, is_primary | `disciplines` (restrict), `therapists` (cascade) | therapist_id + discipline_id |
| `therapist_category` | therapist_id, category_id, is_primary | `categories` (cascade), `therapists` (cascade) | therapist_id + category_id |
| `therapist_populations` | therapist_id, client_population_id | `client_populations` (cascade), `therapists` (cascade) | therapist_id + client_population_id |
| `therapist_languages` | therapist_id, language_id | `languages` (cascade), `therapists` (cascade) | therapist_id + language_id |
| `therapist_social_links` | therapist_id, platform, url | `therapists` (cascade) | therapist_id + platform |
| `professional_registrations` | therapist_id, discipline_id, professional_authority_id, category, registration_number, expires_on, status, verified_at | `disciplines` (set null), `professional_authorities` (restrict), `therapists` (cascade) | therapist_id + professional_authority_id + registration_number |
| `professional_qualifications` | therapist_id, type, name, institution, year, sort_order | `therapists` (cascade) | none |
| `professional_memberships` | therapist_id, organisation, membership_number, since_year | `therapists` (cascade) | none |
| `therapist_verifications` | therapist_id, status, submitted_at, reviewer_id, decided_at, expires_on, register_checked, qualification_checked, title_checked, message_to_therapist, internal_notes | `users` (set null), `therapists` (cascade) | none |
| `therapist_verification_documents` | uuid, therapist_id, therapist_verification_id, type, original_name, path, mime_type, size_bytes, sha256, scan_status | `therapists` (cascade), `therapist_verifications` (set null) | uuid |
| `practices` | owner_user_id, name, slug, description, is_active, deleted_at | `users` (restrict) | slug |
| `practice_members` | practice_id, user_id, role | `practices` (cascade), `users` (cascade) | practice_id + user_id |

### Places

Provinces, municipalities, cities and suburbs are reference data. Coordinates are approximate town centres.

| Table | Columns | Points to | Unique |
|---|---|---|---|
| `provinces` | name, slug, code, latitude, longitude, description, sort_order, is_active | none | code, name, slug |
| `municipalities` | province_id, name, slug, type, is_active | `provinces` (restrict) | province_id + name, slug |
| `cities` | province_id, municipality_id, name, slug, latitude, longitude, description, is_popular, is_active | `municipalities` (set null), `provinces` (restrict) | province_id + name, slug |
| `suburbs` | city_id, name, slug, postal_code, latitude, longitude, is_active | `cities` (restrict) | city_id + name, slug |
| `location_aliases` | alias, locatable_type, locatable_id | none | alias + locatable_type + locatable_id |
| `practice_locations` | therapist_id, practice_id, name, premises_type, province_id, city_id, suburb_id, street_address, building, floor_suite, postal_code, latitude, longitude, hide_address, has_parking, wheelchair_accessible, near_public_transport, accessibility_notes, directions, telephone, is_primary, is_active, deleted_at | `cities` (restrict), `practices` (set null), `provinces` (restrict), `suburbs` (set null), `therapists` (cascade) | none |

### Services

Decision 3: whether a service is online or face-to-face lives in `service_modes`, one row per service and mode, with its own fee and length. `service_locations` says where the face-to-face version happens.

| Table | Columns | Points to | Unique |
|---|---|---|---|
| `therapist_services` | therapist_id, name, description, accepts_medical_aid, accepts_new_clients, is_bookable, is_active, buffer_minutes, min_notice_hours, max_window_days, sort_order, deleted_at | `therapists` (cascade) | none |
| `service_modes` | therapist_service_id, mode, fee_cents, duration_minutes, offers_video, offers_telephone, offers_other_online | `therapist_services` (cascade) | therapist_service_id + mode |
| `service_locations` | therapist_service_id, practice_location_id | `practice_locations` (cascade), `therapist_services` (cascade) | therapist_service_id + practice_location_id |
| `service_populations` | therapist_service_id, client_population_id | `client_populations` (cascade), `therapist_services` (cascade) | therapist_service_id + client_population_id |
| `service_availability_rules` | therapist_service_id, mode, weekday, start_time, end_time | `therapist_services` (cascade) | none |

### Medical aid

Decision 2: acceptance is recorded per scheme with `plan_scope` (`all`, `selected` or `unconfirmed`), and per plan in `therapist_medical_scheme_plans`.

| Table | Columns | Points to | Unique |
|---|---|---|---|
| `medical_scheme_administrators` | name, website, is_active | none | name |
| `medical_schemes` | administrator_id, merged_into_id, name, short_name, slug, membership_type, website, description, is_popular, is_active, effective_from, reviewed_on, source_url, sort_order | `medical_scheme_administrators` (set null), `medical_schemes` (set null) | name, slug |
| `medical_scheme_aliases` | medical_scheme_id, alias | `medical_schemes` (cascade) | alias |
| `medical_scheme_plans` | medical_scheme_id, name, series, network, benefit_category, benefit_year, is_active, reviewed_on, sort_order | `medical_schemes` (cascade) | medical_scheme_id + name |
| `therapist_medical_schemes` | therapist_id, medical_scheme_id, plan_scope, direct_billing, client_claims, referral_required, gp_referral_required, preauthorisation_required, scheme_rates_accepted, covered_mode, plan_restrictions, conditions, confirmed_at | `medical_schemes` (restrict), `therapists` (cascade) | therapist_id + medical_scheme_id |
| `therapist_medical_scheme_plans` | therapist_medical_scheme_id, medical_scheme_plan_id | `medical_scheme_plans` (cascade), `therapist_medical_schemes` (cascade) | therapist_medical_scheme_id + medical_scheme_plan_id |

### Subscriptions and payments

Money is stored in whole cents. A practitioner has at most one `subscriptions` row, and its history is kept beside it.

| Table | Columns | Points to | Unique |
|---|---|---|---|
| `subscription_plans` | key, name, tagline, monthly_cents, annual_cents, trial_days, rank, is_public, is_active | none | key |
| `subscription_features` | key, name, description, type, is_visible, sort_order | none | key |
| `subscription_plan_features` | subscription_plan_id, subscription_feature_id, is_enabled, limit_value | `subscription_features` (cascade), `subscription_plans` (cascade) | subscription_plan_id + subscription_feature_id |
| `entitlement_overrides` | therapist_id, subscription_feature_id, is_enabled, limit_value, expires_at, reason, granted_by | `users` (set null), `subscription_features` (cascade), `therapists` (cascade) | therapist_id + subscription_feature_id |
| `subscriptions` | therapist_id, subscription_plan_id, pending_plan_id, billing_interval, pending_interval, status, started_at, trial_ends_at, current_period_start, current_period_end, grace_ends_at, cancel_at_period_end, cancelled_at, ended_at, gateway, gateway_token, coupon_id, coupon_payments_left, failed_attempts, next_retry_at | `coupons` (set null), `subscription_plans` (set null), `subscription_plans` (restrict), `therapists` (restrict) | therapist_id |
| `subscription_history` | subscription_id, event, from_status, to_status, from_plan_id, to_plan_id, actor_id, note | `users` (set null), `subscription_plans` (set null), `subscriptions` (cascade), `subscription_plans` (set null) | none |
| `subscription_payments` | reference, subscription_id, therapist_id, subscription_plan_id, coupon_id, billing_interval, purpose, list_cents, discount_cents, credit_cents, amount_cents, status, gateway, gateway_payment_id, attempts, period_start, period_end, last_attempt_at, paid_at, failure_reason | `coupons` (set null), `subscriptions` (restrict), `subscription_plans` (restrict), `therapists` (restrict) | gateway_payment_id, reference |
| `payment_transactions` | subscription_payment_id, gateway, type, gateway_reference, amount_cents, fee_cents, status, message | `subscription_payments` (set null) | none |
| `invoices` | number, subscription_payment_id, therapist_id, billed_to, billed_email, description, subtotal_cents, discount_cents, vat_cents, total_cents, issued_at | `subscription_payments` (restrict), `therapists` (restrict) | number, subscription_payment_id |
| `coupons` | code, description, type, value, trial_days, duration_payments, subscription_plan_id, billing_interval, max_redemptions, starts_at, ends_at, is_active | `subscription_plans` (set null) | code |
| `coupon_redemptions` | coupon_id, therapist_id, subscription_id | `coupons` (cascade), `subscriptions` (cascade), `therapists` (cascade) | coupon_id + therapist_id |
| `webhook_events` | gateway, event_key, status, payload, error, processed_at | none | gateway + event_key |
| `featured_listings` | therapist_id, placement, target_id, starts_at, ends_at, price_cents, is_active | `therapists` (cascade) | none |

### Calendar and bookings

Times are stored in UTC. `blocked_from` and `blocked_until` include the buffer. Service name, fee and notice periods are copied onto the booking, so later edits do not change what was agreed.

| Table | Columns | Points to | Unique |
|---|---|---|---|
| `therapist_working_hours` | therapist_id, weekday, start_time, end_time, mode, practice_location_id | `practice_locations` (cascade), `therapists` (cascade) | none |
| `therapist_availability_exceptions` | therapist_id, date, is_closed, start_time, end_time, reason | `therapists` (cascade) | none |
| `therapist_calendar_blocks` | therapist_id, calendar_integration_id, starts_at, ends_at, source, reason | `calendar_integrations` (cascade), `therapists` (cascade) | none |
| `therapist_booking_settings` | therapist_id, confirmation_mode, slot_interval_minutes, buffer_minutes, min_notice_hours, max_window_days, cancel_notice_hours, reschedule_notice_hours, cancellation_policy, online_instructions, closed_on_public_holidays, waiting_list_enabled | `therapists` (cascade) | therapist_id |
| `public_holidays` | date, name | none | date |
| `bookings` | reference, therapist_id, therapist_service_id, practice_location_id, user_id, mode, online_channel, starts_at, ends_at, blocked_from, blocked_until, timezone, status, service_name, duration_minutes, fee_cents, first_name, last_name, email, phone, message, cancel_notice_hours, reschedule_notice_hours, terms_accepted_at, confirmed_at, cancelled_at, cancellation_reason, external_event_id | `practice_locations` (restrict), `therapists` (restrict), `therapist_services` (restrict), `users` (set null) | reference |
| `booking_status_history` | booking_id, from_status, to_status, actor, actor_id, note | `users` (set null), `bookings` (cascade) | none |
| `booking_reschedule_requests` | booking_id, requested_by, previous_starts_at, proposed_starts_at, previous_status, status, reason, responded_at | `bookings` (cascade) | none |
| `booking_notifications` | booking_id, type, for_starts_at, sent_at | `bookings` (cascade) | booking_id + type + for_starts_at |
| `calendar_integrations` | therapist_id, provider, account_email, calendar_id, access_token, refresh_token, token_expires_at, status, last_synced_at, last_error | `therapists` (cascade) | therapist_id + provider |
| `calendar_sync_events` | calendar_integration_id, booking_id, action, status, message | `bookings` (set null), `calendar_integrations` (cascade) | none |
| `waiting_list_entries` | therapist_id, user_id, name, email, phone, preferred_mode, status, consented_at, notified_at | `therapists` (cascade), `users` (set null) | therapist_id + email |

### Enquiries, reviews and saved items

A review needs a completed booking (`booking_id` is unique).

| Table | Columns | Points to | Unique |
|---|---|---|---|
| `enquiries` | uuid, therapist_id, user_id, practice_location_id, name, email, phone, preferred_mode, contact_method, message, status, is_spam, fingerprint, consented_at, read_at, deleted_at | `practice_locations` (set null), `therapists` (restrict), `users` (set null) | uuid |
| `enquiry_notes` | enquiry_id, user_id, body | `enquiries` (cascade), `users` (cascade) | none |
| `enquiry_status_history` | enquiry_id, from_status, to_status, actor_id | `users` (set null), `enquiries` (cascade) | none |
| `therapist_reviews` | therapist_id, booking_id, user_id, display_name, rating, body, status, response, response_status, dispute_reason, moderated_by, moderated_at | `bookings` (restrict), `users` (set null), `therapists` (cascade), `users` (set null) | booking_id |
| `review_reports` | therapist_review_id, user_id, reason, status | `therapist_reviews` (cascade), `users` (set null) | none |
| `favourites` | user_id, therapist_id | `therapists` (cascade), `users` (cascade) | user_id + therapist_id |
| `recently_viewed_therapists` | user_id, therapist_id, viewed_at | `therapists` (cascade), `users` (cascade) | user_id + therapist_id |

### Content and SEO

| Table | Columns | Points to | Unique |
|---|---|---|---|
| `blog_categories` | name, slug, description | none | name, slug |
| `blog_posts` | blog_category_id, author_id, therapist_id, title, slug, excerpt, body, image_path, author_name, reviewed_by, status, editor_note, seo_title, seo_description, published_at, deleted_at | `users` (set null), `blog_categories` (set null), `therapists` (set null) | slug |
| `cms_pages` | slug, title, body, seo_title, seo_description, is_published, is_system | none | slug |
| `faqs` | audience, question, answer, sort_order, is_active | none | none |
| `seo_landing_pages` | path, heading, seo_title, seo_description, intro, force_noindex | none | path |
| `redirects` | from_path, to_path, status_code | none | from_path |
| `newsletter_subscribers` | email, status, consented_at, confirmed_at, unsubscribed_at | none | email |
| `contact_messages` | name, email, subject, message, status | none | none |

### Operations

| Table | Columns | Points to | Unique |
|---|---|---|---|
| `system_settings` | key, value | none | key |
| `audit_logs` | user_id, action, subject_type, subject_id, summary, changes, ip_address | `users` (set null) | none |
| `data_subject_requests` | reference, user_id, name, email, type, details, status, due_on, outcome, handled_by, completed_at | `users` (set null), `users` (set null) | reference |
| `therapist_daily_stats` | therapist_id, date, profile_views, contact_clicks, enquiries, bookings | `therapists` (cascade) | therapist_id + date |
| `search_daily_stats` | date, dimension, value, searches | none | date + dimension + value |
| `jobs` | queue, payload, attempts, reserved_at, available_at | none | none |
| `job_batches` | name, total_jobs, pending_jobs, failed_jobs, failed_job_ids, options, cancelled_at, finished_at | none | none |
| `failed_jobs` | uuid, connection, queue, payload, exception, failed_at | none | uuid |
| `cache` | key, value, expiration | none | none |
| `cache_locks` | key, owner, expiration | none | none |
| `migrations` | migration, batch | none | none |

`id`, `created_at` and `updated_at` are left out of the lists.

## How double bookings are prevented

`BookingService::create()` opens a transaction, locks the practitioner's row with `SELECT ... FOR UPDATE`, checks that the slot is still free including buffers, and only then inserts. Two people booking the same time are therefore handled one after the other. A plain unique index cannot do this, because appointments of different lengths overlap without starting at the same moment. `BookingConcurrencyTest` starts six real processes at once and expects exactly one booking.

## Differences from the brief

| In the brief | What was built | Why |
|---|---|---|
| Service prices table | Fee and duration on `service_modes` | The price depends on the service and mode, and nothing else needed its own row. |
| Category translations | Not created | The site has one language. An empty table would only suggest otherwise. |
| Practice accounts | `practices` and `practice_members` exist, with an inactive plan | The brief puts this in the third release. The structure is ready, but there are no screens. |

## Changing the schema

Add a new migration. Never edit one that has run in production, and never change production tables by hand. `deploy/deploy.sh` takes a database backup before it migrates.
