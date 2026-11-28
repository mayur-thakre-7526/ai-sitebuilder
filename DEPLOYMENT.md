# Railway Production Deployment Guide — AI SiteBuilder

> [!IMPORTANT]
> **Status:** Production deployment on **Railway** is prepared but **not yet deployed** (application currently runs verified on localhost only). Do not commit real API keys, database passwords, or `APP_KEY` values to Git.

---

## 1. Runtime & Platform Requirements

Verified against [`composer.json`](composer.json) and locked Symfony 8.x dependencies in [`composer.lock`](composer.lock):

- **PHP Version:** `>= 8.4.1` (`"php": "^8.4"` configured in `composer.json`; Railpack defaults to PHP `8.4`, compatible with local PHP `8.5.13`)
- **Required PHP Extensions:** `curl`, `dom`, `fileinfo`, `gd`, `mbstring`, `openssl`, `pdo_mysql`, `xml` (plus Composer defaults `ctype`, `filter`, `hash`, `iconv`, `json`, `libxml`, `pcre`, `phar`, `session`, `tokenizer`, `xmlwriter`)
- **Database:** Managed **MySQL 8.0+**
- **Frontend Build:** Node.js & npm (`npm ci && npm run build` generating `public/build/manifest.json` + compiled CSS containing Classic, Professional, and Modern themes)
- **Builder & Web Server:** Railway **Railpack** builder using **FrankenPHP** serving `/app/public` (no `Dockerfile` needed; never use `php artisan serve` in production)
- **PHP Runtime Overrides ([`php.ini`](php.ini)):**
  - `upload_max_filesize = 12M`
  - `post_max_size = 30M`
  - `max_file_uploads = 20`
  - `memory_limit = 256M` (bounded memory supporting GD 25M-pixel photo sanitization without `-1`)
  - `max_execution_time = 120` (bounded timeout matching Gemini/Tavily synchronous research within Railway's ~5 minute edge proxy timeout)

---

## 2. Step-by-Step Railway Dashboard Setup

1. **Create Railway Account:** Sign in at [railway.com](https://railway.com) (free trial availability determines runtime/volume quotas).
2. **Connect GitHub:** Grant Railway access to your `ai-sitebuilder` GitHub repository in Account Settings.
3. **Create Project:** Click **New Project** -> **Deploy from GitHub repo** (or create an **Empty Project** first so you can add MySQL alongside the app).
4. **Provision MySQL Service:** Inside the project canvas, click **+ Create** -> **Database** -> **Add MySQL** (uses private internal Railway networking without exposing MySQL publicly unless explicitly enabled).
5. **Connect `ai-sitebuilder` Repository:** Add/select your GitHub repository service (`ai-sitebuilder`, branch `main`). Railway detects PHP/Laravel automatically via **Railpack**.
6. **Configure Database Reference Variables:** In the `ai-sitebuilder` service -> **Variables**, add:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=${{MySQL.MYSQLHOST}}
   DB_PORT=${{MySQL.MYSQLPORT}}
   DB_DATABASE=${{MySQL.MYSQLDATABASE}}
   DB_USERNAME=${{MySQL.MYSQLUSER}}
   DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}
   ```
7. **Configure PHP Runtime & Extensions:**
   - Railpack reads `"php": "^8.4"` and all `ext-*` entries from `composer.json` and applies root `php.ini`.
   - Optionally verify/pin extensions explicitly by adding:
     ```env
     RAILPACK_PHP_EXTENSIONS=gd,pdo_mysql,curl,openssl,fileinfo,mbstring,dom,xml
     ```
8. **Configure Gemini & Tavily Secrets (Variables Tab Only):**
   ```env
   GEMINI_API_KEY=CONFIGURE_IN_RAILWAY
   GEMINI_MODEL=gemini-3.1-flash-lite
   TAVILY_API_KEY=CONFIGURE_IN_RAILWAY
   ```
9. **Configure Application & Security Variables:**
   Generate an application key **once** locally on your machine with:
   ```bash
   php artisan key:generate --show
   ```
   Copy that generated value into Railway **Variables** (do **not** regenerate `APP_KEY` on every deployment or existing user sessions will break):
   ```env
   APP_NAME="AI SiteBuilder"
   APP_ENV=production
   APP_DEBUG=false
   APP_KEY=GENERATED_PRODUCTION_KEY
   APP_URL=https://YOUR_ACTUAL_RAILWAY_DOMAIN

   SESSION_DRIVER=database
   SESSION_SECURE_COOKIE=true
   SESSION_HTTP_ONLY=true

   CACHE_STORE=database
   QUEUE_CONNECTION=database

   FILESYSTEM_DISK=local
   LOG_CHANNEL=stderr
   ```
10. **Attach Persistent Storage Volume:**
    - Railpack places your repository at `/app`.
    - `FILESYSTEM_DISK=local` stores original uploads (`businesses/{id}/...`) and GD-sanitized public gallery copies (`published-websites/{website_id}/{token}.{ext}`) in `storage/app/private`.
    - In `ai-sitebuilder` service -> **Settings** -> **Volumes** (or canvas **+ Create -> Volume**), attach a persistent volume with the exact mount path:
      ```text
      /app/storage/app/private
      ```
    - If container logs report permission denied writing uploads, add:
      ```env
      RAILWAY_RUN_UID=0
      ```
    - Note: Railpack runs `php artisan storage:link` for `storage/app/public` (`public` disk), which does **not** expose `/app/storage/app/private`. Never move user uploads under `public/`.
11. **Configure Production Build & Startup (Avoid Duplicate Migrations):**
    - Railpack builds automatically with `composer install --no-dev --optimize-autoloader` and `npm ci && npm run build` (`vite build` produces `public/build/manifest.json`). Ensure `public/hot`, `node_modules/`, and `vendor/` remain excluded from Git.
    - **Database Migration Safety (Run Once, Never Destructive):**
      - *Option A (Railpack Default — Recommended):* Leave Pre-Deploy Command empty; Railpack's container startup executes `php artisan migrate --force` once automatically.
      - *Option B (Explicit Pre-Deploy):* Set Pre-Deploy Command to `php artisan migrate --force` **and** set `RAILPACK_SKIP_MIGRATIONS=true` so migrations do not run twice.
      - **Never** run `migrate:fresh`, `migrate:reset`, or `db:wipe` in production.
12. **Configure Health Check:**
    - In service -> **Settings** -> **Deploy**, set **Healthcheck Path** to:
      ```text
      /up
      ```
    - Ensure Laravel trusts Railway's TLS proxy (configured in [`bootstrap/app.php`](bootstrap/app.php) via `$middleware->trustProxies(at: '*')`) so HTTPS canonical URLs, secure cookies, and rate-limiting client IPs work cleanly.
13. **Generate Public HTTPS Domain:**
    - In service -> **Settings** -> **Networking** -> **Public Networking**, click **Generate Domain**.
14. **Set `APP_URL`:**
    - Copy the generated `https://...up.railway.app` domain into `APP_URL` in **Variables** (no trailing slash) and redeploy cleanly.
15. **Verify Health, Migrations & Live Workflow:**
    - Confirm `GET https://YOUR_ACTUAL_RAILWAY_DOMAIN/up` returns HTTP `200`.
    - Confirm migrations completed (`cache`, `sessions`, `jobs`, `users`, `businesses`, `business_sources`, `business_facts`, `websites`, `website_sections`).
    - Register an owner account, run research/extraction to verify outbound HTTPS connectivity to `generativelanguage.googleapis.com` and `api.tavily.com`, publish a test site, upload a test photo, trigger a redeploy, and verify the uploaded file and published `/sites/{slug}/images/{token}` still load cleanly (confirming persistent volume mount).

---

## 3. Free-Trial, Storage & Troubleshooting Notes

- **Free-Trial & Scaling Limits:** Railway volumes attach to a single service replica (`1` instance) and free-trial accounts have capped monthly compute credits and disk size; zero-downtime multi-replica scaling is unsupported with local disk volumes (would require S3-compatible object storage later).
- **Large / Slow Research Requests:** `max_execution_time = 120` bounds synchronous PHP execution safely inside Railway's ~5-minute gateway timeout, while large free-tier AI runs should still avoid stacking excessive simultaneous PDFs/URLs in a single request.
- **Common Troubleshooting:**
  - *Mixed HTTP/HTTPS URLs or 419 CSRF Errors:* Confirm `APP_URL=https://...`, `SESSION_SECURE_COOKIE=true`, and `$middleware->trustProxies(at: '*')` is active in `bootstrap/app.php`.
  - *Uploads Disappear After Deploy:* Verify the Volume mount path is exact (`/app/storage/app/private`, not `/storage/app/private`).
  - *Permission Denied on Uploads:* Set `RAILWAY_RUN_UID=0` in Railway Variables.
  - *Gemini / Tavily `429` or `432` Errors:* Check free-tier API quota limits in Google AI Studio / Tavily dashboards.
  - *Class `GdImage` or `imagecreatefromstring` Error:* Verify `gd` extension is active in `composer.json` / `RAILPACK_PHP_EXTENSIONS`.
