# Deployment

The release script was run twice in a test folder, including migrations, seeding, the backup before migrating and the switch to the new version. A backup was restored with the restore script, and the nginx file passed a syntax check. The rest, such as certificates, supervisor and cron, **has not been run on a real server**. Try the whole thing on a staging server first.

## Before you start

| You need                                                                    | For                                                                      |
| --------------------------------------------------------------------------- | ------------------------------------------------------------------------ |
| Ubuntu 24.04 server, 2 CPUs and 4 GB memory or more                         | Everything                                                               |
| DNS for `therapista.co.za` and `www`                                        | The site and its certificate                                             |
| PayFast merchant account with **tokenization** and a passphrase switched on | Subscriptions                                                            |
| An email provider, with SPF, DKIM and DMARC set for the domain              | Confirmations and reminders                                              |
| Storage outside this server, S3-compatible                                  | Backups                                                                  |
| Google Cloud project with the Calendar API and a consent screen             | Calendar connection. Google may need weeks to verify it, so apply early. |

## 1. Install the software

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y nginx mysql-server redis-server supervisor certbot git unzip p7zip-full \
  php8.3-{fpm,cli,mysql,redis,gd,intl,mbstring,xml,zip,curl,bcmath}
```

Install Composer 2 and Node.js 22 from their official sites. Allow only SSH, HTTP and HTTPS through the firewall. MySQL and Redis must listen on `127.0.0.1` only.

## 2. Create the user and folders

```bash
sudo adduser --disabled-password --gecos "" therapista
sudo mkdir -p /var/www/therapista/{releases,shared/storage/{app/{public,private,backups},framework/{cache/data,sessions,views},logs}} /var/log/therapista /var/www/letsencrypt
sudo chown -R therapista:therapista /var/www/therapista /var/log/therapista
sudo chmod 750 /var/www/therapista/shared
sudo usermod -aG therapista www-data
```

In `/etc/php/8.3/fpm/pool.d/www.conf` set `user = therapista` and `group = therapista`, and keep `listen.owner = www-data`. Allow the release script to reload PHP:

```bash
echo 'therapista ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm' | sudo tee /etc/sudoers.d/therapista
```

## 3. Create the database

```sql
CREATE DATABASE therapista CHARACTER SET utf8mb4;
CREATE USER 'therapista'@'localhost' IDENTIFIED BY '<long random password>';
GRANT ALL ON therapista.* TO 'therapista'@'localhost';
GRANT PROCESS ON *.* TO 'therapista'@'localhost';  -- needed for backups
```

## 4. Write the production settings

Copy `.env.example` to `/var/www/therapista/shared/.env`, run `chmod 600` on it, and set at least these:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://therapista.co.za
APP_KEY=                      # php artisan key:generate --show
LOG_STACK=daily
LOG_LEVEL=warning
DB_PASSWORD=
SESSION_SECURE_COOKIE=true
MAIL_MAILER=smtp              # and the other MAIL_ values
PAYFAST_SANDBOX=false
PAYFAST_MERCHANT_ID=
PAYFAST_MERCHANT_KEY=
PAYFAST_PASSPHRASE=
OPS_ALERT_EMAIL=
BACKUP_ARCHIVE_PASSWORD=
BACKUP_S3_BUCKET=             # and the other BACKUP_S3_ values
```

Store `APP_KEY` and `BACKUP_ARCHIVE_PASSWORD` in a password manager too. Without `APP_KEY`, all personal information is lost for good, sign-in addresses included. Without the other, backups cannot be opened.

If MySQL or Redis runs on another server, encrypt those connections with `MYSQL_ATTR_SSL_CA` and a `tls://` address in `REDIS_HOST`. Choose a server with an encrypted disk if your host offers one.

Without `BACKUP_S3_BUCKET`, backups stay on the same server and are lost with it.

## 5. Install the server files

| From                                | To                                           |
| ----------------------------------- | -------------------------------------------- |
| `deploy/php/therapista.ini`         | `/etc/php/8.3/fpm/conf.d/99-therapista.ini`  |
| `deploy/supervisor/therapista.conf` | `/etc/supervisor/conf.d/therapista.conf`     |
| `deploy/cron/therapista`            | `/etc/cron.d/therapista`, after step 6       |
| `deploy/nginx/therapista.conf`      | `/etc/nginx/sites-available/therapista.conf` |

## 6. Make the first release

`deploy.sh` releases `main` unless you name another branch.

```bash
sudo -iu therapista bash /path/to/deploy.sh
cd /var/www/therapista/current
sudo -u therapista php artisan db:seed --force       # roles, plans, places, schemes, pages
sudo -u therapista php artisan therapista:admin
```

The script ends by opening the site, which fails the first time because nginx is not ready yet. That is expected. Do not run `DemoSeeder`.

## 7. Turn on HTTPS

Enable only the port 80 block, reload nginx, then:

```bash
sudo certbot certonly --webroot -w /var/www/letsencrypt -d therapista.co.za -d www.therapista.co.za \
  --deploy-hook "systemctl reload nginx"
sudo nginx -t && sudo systemctl reload nginx          # with the whole file enabled
sudo supervisorctl reread && sudo supervisorctl update
```

## 8. Connect the outside services

- **PayFast.** The site sends its notification address with each payment: `https://therapista.co.za/webhooks/payfast`. Check the address ranges as described in [SECURITY.md](SECURITY.md#payments). Then subscribe with a real card, confirm that the subscription becomes active and refund it.
- **Google.** Add `https://therapista.co.za/practice/calendar/google/callback` as an authorised redirect address.
- **Search engines.** Submit `https://therapista.co.za/sitemap.xml` in Google Search Console.

## Later releases

```bash
sudo -iu therapista /var/www/therapista/current/deploy/deploy.sh
```

It builds beside the running version, backs up the database, migrates, switches over and restarts the workers. If a step fails before the switch, the old version keeps running.

To go back: `ln -sfn /var/www/therapista/releases/<previous> /var/www/therapista/current`, then reload PHP and run `php artisan queue:restart`. This does not undo migrations. Write migrations that the previous version can live with.

## Backups

The backup includes the media library, so many large videos make it larger and slower. Keep long videos few.

Every night the database and uploads are packed, encrypted and sent to `BACKUP_DISK`. All are kept for 7 days, then daily, weekly, monthly and yearly copies thin out over two years. A failed or old backup sends an email.

Test a restore every month, and before launch:

```bash
BACKUP_ARCHIVE_PASSWORD=... deploy/restore-test.sh therapista-2026-12-25-01-30-00.zip
```

It uses its own scratch database, so its MySQL user in `~/.my.cnf` must be allowed to create `therapista_restore_test`.

For a real restore, put the site in maintenance mode, back up what is left, load the dump into the live database, copy `app/` from the archive to `shared/storage/app/`, and bring the site back.

## Monitoring

| What                                                              | How                                                                                                        |
| ----------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| Is the site up                                                    | Point an outside monitor, such as UptimeRobot, at `https://therapista.co.za/up`                            |
| Database, Redis, queue, scheduler, failed jobs, payments, backups | Checked hourly. Problems go to `OPS_ALERT_EMAIL` and show under Admin, Health.                             |
| Errors                                                            | `storage/logs`. For grouped alerts, add a service such as Sentry or Laravel Nightwatch. None is installed. |
| Processor, memory, disk                                           | Your host's alerts. Warn at 80% disk use.                                                                  |
| Slow queries                                                      | `slow_query_log = 1` and `long_query_time = 1` in MySQL                                                    |

The hourly check runs on this server, so it cannot report that the server itself is down. The outside monitor is not optional.

## Launch checklist

**Business and legal**

- [ ] An attorney has reviewed the terms, privacy policy and other legal pages
- [ ] Information Officer appointed, registered, and entered in Settings
- [ ] Company name, address and VAT number entered in Settings
- [ ] Prices confirmed under Admin, Plans
- [ ] Someone qualified has reviewed the six guides
- [ ] Crisis and emergency numbers called and confirmed
- [ ] Medical scheme plans updated for the new year

**Server**

- [ ] Domain and HTTPS work, and `www` redirects
- [ ] `APP_DEBUG=false` and `APP_ENV=production`
- [ ] Admin, Health shows no critical problem, and Encryption is green
- [ ] `APP_KEY` and `BACKUP_ARCHIVE_PASSWORD` are in a password manager
- [ ] A backup has arrived off the server and been restored
- [ ] Outside uptime monitor active
- [ ] Email arrives in Gmail and Outlook, not in spam

**The site**

- [ ] Administrator uses two-factor authentication
- [ ] No demo accounts exist
- [ ] A test practitioner registered, uploaded documents and was verified
- [ ] Basic and Premium each paid for with a real card, then refunded
- [ ] A failed renewal and a cancellation behave as expected
- [ ] Search works by speciality, place and medical aid plan
- [ ] A client booked, moved and cancelled an appointment, and both sides got email
- [ ] Emergency notice visible on the home page, profiles and forms
- [ ] `/sitemap.xml` and `/robots.txt` are correct
- [ ] Checked on a real iPhone and a real Android phone
- [ ] Enough verified practitioners listed that searches in the main cities return results
