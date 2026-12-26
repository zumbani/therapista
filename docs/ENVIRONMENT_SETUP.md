# Setting up a development environment

## What you need

|          | Version used to build this                                   |
| -------- | ------------------------------------------------------------ |
| PHP      | 8.3, with `bcmath curl gd intl mbstring mysql redis xml zip` |
| Composer | 2                                                            |
| Node.js  | 22                                                           |
| MySQL    | 8.0                                                          |
| Redis    | 7                                                            |

## Steps

```bash
git clone https://github.com/zumbani/therapista.git && cd therapista
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Create the databases, then put the user and password in `.env`:

```sql
CREATE DATABASE therapista CHARACTER SET utf8mb4;
CREATE USER 'therapista'@'localhost' IDENTIFIED BY 'choose-a-password';
GRANT ALL ON `therapista%`.* TO 'therapista'@'localhost';
```

The grant covers `therapista_test` and the numbered copies that parallel tests create.

```bash
php artisan migrate --seed                       # tables, reference data, plans, pages
php artisan db:seed --class=DemoSeeder           # optional: made-up practitioners, local only
php artisan db:seed --class=ArticleDemoSeeder    # optional: example articles for them
php artisan storage:link
npm run build
```

Then run these, each in its own terminal:

```bash
php artisan serve
npm run dev
php artisan queue:work
php artisan schedule:work
```

## Demo accounts

`DemoSeeder` creates these, all with the password `password`. Never run it in production.

| Email                  | What it is                            |
| ---------------------- | ------------------------------------- |
| `admin@example.com`    | Administrator                         |
| `verifier@example.com` | Verification administrator            |
| `support@example.com`  | Support administrator                 |
| `naledi@example.com`   | Practitioner on Premium               |
| `themba@example.com`   | Practitioner on Basic                 |
| `pending@example.com`  | Practitioner waiting for verification |
| `client@example.com`   | Client                                |

Staff need two-factor authentication everywhere except when `APP_ENV=local`.

## Outside services

Everything below is optional in development. When a key is missing, the feature is hidden or falls back as described.

| Service              | Variables                                  | Without it                                                                          |
| -------------------- | ------------------------------------------ | ----------------------------------------------------------------------------------- |
| PayFast              | `PAYFAST_*`                                | Subscriptions cannot be paid for. `.env.example` lists the shared sandbox merchant. |
| Google Calendar      | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | The connection option is hidden.                                                    |
| Email                | `MAIL_*`                                   | Messages are written to `storage/logs/laravel.log`.                                 |
| Cloudflare Turnstile | `TURNSTILE_*`                              | A hidden field, a timing check and rate limits still apply.                         |
| BulkSMS              | `SMS_DRIVER=bulksms`, `BULKSMS_*`          | Reminders go by email only.                                                         |
| ClamAV               | `CLAMAV_HOST`                              | Documents are marked as not scanned.                                                |

PayFast cannot reach `localhost`. To test a complete payment, expose the site through a tunnel and set `APP_URL` to the tunnel address. The notification address is `/webhooks/payfast`.

## Checks

```bash
php artisan test --parallel      # needs MySQL
vendor/bin/phpstan analyse --memory-limit=1G
vendor/bin/pint
npm run types:check
npx vp check                     # add --fix to apply formatting
```

`composer ci:check` runs all of them, and so does GitHub Actions on a pull request.
