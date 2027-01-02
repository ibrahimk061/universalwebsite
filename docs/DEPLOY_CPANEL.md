# Deploying on cPanel (staging, then live)

Owner decision D-11 (2026-12-14): the store runs on cPanel hosting. This guide sets up one
store. Do staging first; repeat for live with new domains, a new database and new secrets.

Requirements (checked on the owner's hosting 2026-12-14): **Select PHP Version** with PHP 8.3,
**Setup Node.js App** with Node 22 (pick 22.x; 20.9+ also runs Next 16), MySQL, Cron Jobs,
AutoSSL. Redis is not needed.

## 1. Layout

| Part | Address (example) | Folder (outside `public_html`) |
| --- | --- | --- |
| Storefront (Next.js, Node app) | `https://shop.example.com` | `~/store/storefront` |
| API + admin (Laravel) | `https://api.shop.example.com` (admin at `/admin`) | `~/store/api` (document root `~/store/api/public`) |

Keep the code outside `public_html` so only `public/` is reachable from the web.

## 2. One-time setup

1. **Subdomains** (cPanel → Domains): create the storefront domain and the API domain. Set the
   API domain's document root to `store/api/public`.
2. **SSL**: cPanel → SSL/TLS Status → Run AutoSSL for both. Continue only when both show a
   valid certificate.
3. **PHP** (Select PHP Version): 8.3, with extensions `bcmath, ctype, curl, fileinfo, gd,
   intl, mbstring, openssl, pdo_mysql, sodium, tokenizer, xml, zip, dom, simplexml, xmlreader,
   xmlwriter, iconv` (without `dom` the admin panel and the rich-text sanitiser fail with
   "Class DOMDocument not found"). Options:
   `memory_limit` 256M, `upload_max_filesize` and `post_max_size` at least the media library
   limit.
4. **Database** (MySQL Database Wizard): a database, a user with a long random password,
   ALL PRIVILEGES on that database only. Note the full names (cPanel prefixes them).
5. **Mail**: create e.g. `no-reply@example.com` (Email Accounts) for password-reset emails.

## 3. Build the packages

GitHub → Actions → **Release build** → Run workflow. Inputs:

- `site_url`: `https://shop.example.com`
- `api_base_url`: `https://api.shop.example.com/api/v1`
- `store_name`: the store name
- `site_indexable`: `false` for staging, `true` only for the live store

When it finishes, download `backend-release` and `storefront-release` from the run page.
They hold no secrets; the `.env` lives only on the server.

## 4. API and admin (Laravel)

1. File Manager → upload `backend-release.zip` to `~/store/api` → Extract.
2. Create `~/store/api/.env` (permissions 600) from `.env.example`, changing:

   ```dotenv
   APP_NAME="Store name"
   APP_ENV=production          # staging: production too, so errors stay hidden
   APP_DEBUG=false
   APP_URL=https://api.shop.example.com
   LOG_LEVEL=warning
   DB_CONNECTION=mysql
   DB_HOST=localhost
   DB_DATABASE=cpuser_store
   DB_USERNAME=cpuser_store
   DB_PASSWORD=...
   SESSION_DRIVER=database
   SESSION_SECURE_COOKIE=true
   CACHE_STORE=database
   QUEUE_CONNECTION=sync       # tracking calls run after the response; for retries use database + a worker cron (queue:work --stop-when-empty every minute)
   FILESYSTEM_DISK=local
   MAIL_MAILER=smtp
   MAIL_SCHEME=smtps
   MAIL_HOST=mail.example.com
   MAIL_PORT=465
   MAIL_USERNAME=no-reply@example.com
   MAIL_PASSWORD=...
   MAIL_FROM_ADDRESS=no-reply@example.com
   STOREFRONT_URL=https://shop.example.com
   STOREFRONT_REVALIDATE_URL=https://shop.example.com/api/revalidate/
   STOREFRONT_SECRET=...       # openssl rand -hex 32; the SAME value goes in the Node app
   ```

   Remove the `REDIS_*` lines. Never commit this file or paste it into chat.
3. Terminal (cPanel → Advanced → Terminal), run `php -v` first and make sure it says 8.3:

   ```bash
   cd ~/store/api
   php artisan key:generate --force
   php artisan migrate --force
   php artisan storage:link
   php artisan optimize
   php artisan filament:optimize
   php artisan store:create-owner
   ```

   If `php -v` shows another version, use the full path, e.g. `/opt/alt/php83/usr/bin/php`.
   No Terminal? See §4.1.
4. Cron Jobs → every minute:

   ```
   cd ~/store/api && php artisan schedule:run >> /dev/null 2>&1
   ```

   The scheduler also runs scheduled sale prices and the bKash/Nagad `payments:reconcile`
   check, so online payments whose shopper closed the tab are still recorded.

   bKash and Nagad: enter the merchant keys in **Integrations → Payment gateways** (start
   with Sandbox, press **Test connection**, then switch to Live). Give the gateway the
   callback URLs `https://api.<domain>/api/v1/payments/bkash/callback` and
   `…/payments/nagad/callback` if it asks for them, and set `STOREFRONT_URL` in the API
   `.env` so shoppers come back to the store.

5. Check: `https://api.shop.example.com/api/v1/appearance` returns JSON, and
   `https://api.shop.example.com/admin` shows the sign-in page. Sign in as the owner and turn
   on two-factor authentication.

### 4.1 Without Terminal or SSH (cron one-shots)

On CloudLinux hosts the plain `php` in cron is often the web (cgi-fcgi) binary: it prints
`Content-type` headers and console-only commands (e.g. `icons:cache`, `sanctum:prune-expired`)
are missing. Use the CLI binary everywhere, e.g. `/opt/alt/php83/usr/bin/php` (replace `php` in
the commands below and in the scheduler job).

Some hosts hide Terminal. Each command can run once through **Cron Jobs**: add the job with
the "Once Per Minute" setting, wait two minutes, read the output file in File Manager, then
**delete the job**. Never leave a one-shot job in place.

| Step | Cron command |
| --- | --- |
| Check PHP | `/opt/alt/php83/usr/bin/php -v > ~/store/out-php.txt 2>&1` (must say 8.3 and `(cli)`) |
| Shared secret | `openssl rand -hex 32 > ~/store/secret.txt` (copy into both `.env` and the Node app, then delete the file) |
| Install | `cd ~/store/api && (grep -q '^APP_KEY=base64' .env \|\| php artisan key:generate --force) > ~/store/out-1.txt 2>&1 && php artisan migrate --force >> ~/store/out-1.txt 2>&1 && php artisan storage:link >> ~/store/out-1.txt 2>&1 && php artisan optimize >> ~/store/out-1.txt 2>&1 && php artisan filament:optimize >> ~/store/out-1.txt 2>&1` |
| Owner | Create `~/store/owner-password.txt` holding only the password (12+ characters, letters and numbers), then: `cd ~/store/api && php artisan store:create-owner --name="Owner Name" --email=owner@example.com --password-file=/home/USER/store/owner-password.txt > ~/store/out-2.txt 2>&1` (the command deletes the password file, success or not) |
| Demo catalogue (staging only, optional) | `cd ~/store/api && /opt/alt/php83/usr/bin/php artisan store:demo-catalog > ~/store/out-demo.txt 2>&1` adds 6 categories and 10 products marked "Demo" with placeholder photos and prices (safe to run twice). Add `--list=mishtuki-50` for the owner's 50-product test list (10 main categories, codes `DEMO-BC-001`…). Hide them later with `store:demo-catalog --remove` (archives only `DEMO-` products). |

`key:generate` must only ever run once: running it again changes `APP_KEY` and breaks
encrypted settings (integration keys) and sessions. The `grep` guard above skips it when a key
exists; still delete the job right after it runs.

If `storage:link` fails because `symlink()` is disabled, use
`ln -s ~/store/api/storage/app/public ~/store/api/public/storage` as a one-shot instead.

Delete the `out-*.txt` files when done.

## 5. Storefront (Node app)

1. Upload `storefront-release.zip` to `~/store/storefront` → Extract (you should see
   `server.js`, `.next`, `node_modules`, `package.json`; turn on "Show hidden files").
   On CloudLinux, Setup Node.js App refuses an app root that already has `node_modules`
   (it makes its own symlink there). Move the folder one level up to `~/store/node_modules`:
   Node finds it by walking up parent folders.
2. Setup Node.js App → Create Application:
   - Node.js version: 22.x
   - Application mode: Production
   - Application root: `store/storefront`
   - Application URL: the storefront domain
   - Application startup file: `server.js`
   - Environment variables:

     | Name | Value |
     | --- | --- |
     | `API_BASE_URL` | `https://api.shop.example.com/api/v1` |
     | `SITE_URL` | `https://shop.example.com` |
     | `STORE_NAME` | store name |
     | `SITE_INDEXABLE` | `false` (staging) |
     | `STOREFRONT_SECRET` | same value as Laravel |
     | `CLIENT_IP_HEADER` | `x-forwarded-for` (see below) |

   Do **not** click "Run NPM Install": the package already has its `node_modules`.
3. Create → Start. Open the storefront address.
4. In the admin, change something (e.g. add a Scrolling text section), Save draft, then
   Publish: the storefront should change within seconds (this proves the shared secret and
   revalidation work). Publish stays disabled until a draft has been saved.

`CLIENT_IP_HEADER`: rate limits and fraud checks need the shopper's IP. Behind cPanel's
Apache/Passenger the visitor IP usually arrives in `x-forwarded-for` (the last entry, added by
Apache, is used). Verify it: place a test order and check that the order's IP in the admin is
your own public IP. If it shows the server's IP or nothing, every shopper would share one rate
limit, so fix the header name before launch.

## 6. Updating

1. Run **Release build** again for the new commit.
2. API: upload and extract `backend-release.zip` over `~/store/api` (it contains no `.env` or
   uploads, so those stay), then in Terminal:
   `php artisan down && php artisan migrate --force && php artisan optimize && php artisan filament:optimize && php artisan up`.
   Without Terminal, run the same as a cron one-shot with the CLI binary and `cache:clear` too:
   `cd ~/store/api && P=/opt/alt/php83/usr/bin/php; $P artisan down > ~/store/out-up.txt 2>&1; $P artisan migrate --force >> ~/store/out-up.txt 2>&1; $P artisan cache:clear >> ~/store/out-up.txt 2>&1; $P artisan optimize >> ~/store/out-up.txt 2>&1; $P artisan filament:optimize >> ~/store/out-up.txt 2>&1; $P artisan up >> ~/store/out-up.txt 2>&1`.
   If admin tables show a 500 with "The intl PHP extension is required", the **web** PHP lacks
   `intl` (Select PHP Version → Extensions → tick `intl`); the cron CLI may have it while the web doesn't.
   Take a database backup first.
3. Storefront: Setup Node.js App → Stop, delete the old `.next` folder and `~/store/node_modules`,
   extract the new zip, move its `node_modules` up to `~/store/` again, Start.

## 7. Backups and restore test (before launch)

### 7.1 What to back up

| What | Where | Why |
| --- | --- | --- |
| Database | the MySQL database in `.env` (`DB_DATABASE`) | orders, customers, products, settings |
| API settings | `~/store/api/.env` | holds `APP_KEY`: without the **same** key, saved integration keys (couriers, SMS, bKash/Nagad) and sessions cannot be read |
| Uploads | `~/store/api/storage/app` (media library, return photos) | images are not in GitHub |

Everything else (code, `node_modules`, `.next`) comes back from a release build. Keep a copy of
`.env` in a password manager or an encrypted drive, never in email or chat.

### 7.2 Daily automatic backup (no Terminal needed)

1. Use the host's backup tool first if it has one (JetBackup / Backuply: daily database +
   home directory, kept off the server). Check how many days it keeps.
2. Add your own daily database copy as well. In File Manager create `~/.my.cnf`
   (permissions **600**) with:

   ```ini
   [client]
   user=DB_USERNAME
   password="DB_PASSWORD"
   ```

   and create the folder `~/backups` (outside `public_html`). Then **Cron Jobs → Once per day**
   (e.g. 21:00 UTC = 3 AM Dhaka):

   ```bash
   mysqldump --defaults-extra-file=$HOME/.my.cnf --single-transaction --no-tablespaces DB_DATABASE | gzip > $HOME/backups/db-$(date +\%F).sql.gz; find $HOME/backups -name 'db-*.sql.gz' -mtime +14 -delete
   ```

   (`\%` is needed inside cron.) It keeps 14 days.
3. Once a week, download the newest `db-….sql.gz` and a zip of `~/store/api/storage/app`
   to a computer or cloud drive: a backup on the same server doesn't survive losing the server.

### 7.3 Restore test (do it once before launch, then every few months)

1. cPanel → **MySQL Databases**: create an empty database `cpuser_restoretest`, add the store's
   database user to it (all privileges).
2. **phpMyAdmin** → select `cpuser_restoretest` → Import → the newest `db-….sql.gz` → Go.
3. Check it: the tables `orders`, `products`, `users`, `payments` exist and the row counts look
   like the live ones (phpMyAdmin shows counts on the database page).
4. Drop `cpuser_restoretest` afterwards, and write the date in the release checklist.

### 7.4 Real restore (if something goes wrong)

1. Maintenance on: cron one-shot `cd ~/store/api && /opt/alt/php83/usr/bin/php artisan down`.
2. phpMyAdmin → the store database → export it first (even broken data can help), then
   Import the chosen backup.
3. If files were lost: put `.env` back (same `APP_KEY`) and extract the uploads zip into
   `~/store/api/storage/app`.
4. Cron one-shot: `cache:clear`, `optimize`, `filament:optimize`, then `up` (same as §6).
5. Orders placed after the backup are gone from the database: check the staff email
   notifications and the bKash/Nagad merchant panels for payments made in that gap.

## 8. Release checklist (staging)

- [ ] Both domains on HTTPS with valid certificates
- [ ] `APP_DEBUG=false`; an error page shows no stack trace
- [ ] `.env` is 600 and not reachable from the web (`https://api…/.env` returns 404/403)
- [ ] Owner account has 2FA
- [ ] Cron runs (`php artisan schedule:list` shows next run times)
- [ ] Password reset email arrives
- [ ] Test order: place, see it in admin, confirm, cancel
- [ ] Order shows the shopper's IP
- [ ] Appearance Publish updates the storefront
- [ ] Media upload works and images show on the storefront
- [ ] Staging is `noindex` (`/robots.txt` disallows everything)
- [ ] Daily database backup cron runs; a restore test was done (§7.3)
- [ ] Security headers: `curl -I` on both domains shows `X-Frame-Options` and `X-Content-Type-Options`

Going live on the real domain: see `docs/DOMAIN_SWITCH.md`.
