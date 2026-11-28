# AI SiteBuilder

## Overview
AI SiteBuilder is an AI-powered website builder being developed for the Websites.co.in internship assignment (*AI Builds My Website*). It is designed to collect a business's details, documents, links, and photos, verify facts before generation, and publish clean websites.

## Project Status
Currently under development (Phase 1 foundation complete).

## Technology Stack
- Laravel 13
- PHP 8.3+ compatible runtime *(development verified on PHP 8.5.13)*
- MySQL
- Blade
- Tailwind CSS
- Vanilla JavaScript
- Vite

## Implemented Features
- Laravel application foundation
- MySQL database integration
- Reusable Blade layout (`layouts.app`, navbar, and footer partials)
- Responsive landing page implementation (`pages.home`)
- Session-based user registration, login (with rate limiting), and `POST` logout (`AuthController`)
- Protected user dashboard (`GET /dashboard`) displaying user-owned businesses (`DashboardController`)
- Business onboarding intake and details views (`BusinessController`, `businesses` and `business_sources` tables) with ownership enforcement (HTTP 404 for unauthorized access)
- Source extraction & Tavily web research (`ResearchController`, `SourceExtractionService`, `GeminiService`, `SafeUrlFetcher`, `WebSearchService`)
- Business identity confirmation (`GET/POST /businesses/{business}/identity`) requiring explicit user acceptance of sources before fact extraction
- Structured business fact extraction, evidence validation, deterministic conflict detection, missing-information handling, manual edits, and final approval (`FactController`, `FactExtractionService`, `FactVerificationService`, `business_facts` table)
- Supported onboarding inputs:
  - Optional basic details (`name`, `city`, `description`)
  - Valid `http://` / `https://` website URL, Google Business URL, and up to 5 social media links
  - Up to 5 documents (`PDF`, `TXT`, `CSV`, max `10 MB` each)
  - Up to 5 photos (`JPG`, `JPEG`, `PNG`, `WebP`, max `5 MB` each)
  - `25 MB` combined upload size limit stored privately on the `local` filesystem disk (`storage/app/private`)
- AI website generation from owner-confirmed facts with theme selection (`classic`, `professional`, `modern`), database persistence (`websites` and `website_sections`), reusable Blade section templates, and owner-only private preview (`WebsiteController`, `WebsiteGenerationService`, `Website`, `WebsiteSection`)
- Interactive website editor with section customization, theme switching, visibility/order controls, optional section addition, gallery photo selection, single-section AI regeneration, and explicit outdated-draft synchronization (`WebsiteEditorController`, `WebsiteEditorService`)
- Public website publishing with sanitized `published_content` snapshots, guest-accessible `/sites/{slug}` rendering, GD-sanitized tokenized public image delivery (`/sites/{slug}/images/{token}`), republishing with draft isolation, and unpublishing (`WebsitePublishingController`, `PublicWebsiteController`, `WebsitePublishingService`)
- Automated foundation, authentication, onboarding, research, fact verification, website generation, website editor, and website publishing tests

*(Note: Custom domains, password reset, email verification, live production hosting deployment, and live Chrome browser visual verification across Desktop/Tablet/Mobile viewports are not implemented/verified yet. Business fact confirmation represents owner approval of source-backed evidence, not independent third-party verification. Note for local PHP setup: ensure `upload_max_filesize` and `post_max_size` in `php.ini` exceed the 10 MB / 25 MB application limits if uploading larger test files, and run `php artisan config:clear` if caching configuration.)*

## Source Processing & External APIs
- **Gemini Configuration:** Set `GEMINI_API_KEY` and `GEMINI_MODEL` (default `gemini-3.1-flash-lite`) in `.env`. Used via Laravel HTTP Client (`x-goog-api-key` header) for PDF/image extraction, full-site planning, and single-section regeneration.
- **Tavily Web Search Configuration:** Set `TAVILY_API_KEY` in `.env` (`Authorization: Bearer` header, `POST https://api.tavily.com/search` with `search_depth: basic` and `include_answer: false`) for up to 2 bounded queries (max 5 results each) per research run. Free-tier Tavily plans have monthly credit and rate limits (`HTTP 429` / `432`), so queries are bounded and deduplicated.
- **Supported Extraction Formats:** `TXT` and `CSV` (native PHP parsing), `PDF` and `JPG`/`JPEG`/`PNG`/`WebP` (Gemini multimodal input), and public `http://`/`https://` web pages (SSRF-guarded `SafeUrlFetcher` + PHP DOM).
- **Blocked Websites Fallback:** Social/Google Business profiles that return HTTP 401/403/429, login gates, or CAPTCHAs are marked `blocked` cleanly without bypassing restrictions; owners can paste text or upload a screenshot manually.
- **Partial Failure Handling:** Each source runs independently outside long database transactions; if one source or search query fails or returns empty results, previously saved sources/results remain preserved and failed sources can be retried individually.
- **Consent & Privacy:** External processing requires explicit server-validated user consent before sending uploaded documents/images or confirmed section facts to Gemini or business name/city to Tavily.

## Planned Features
- Production hosting deployment & live visual QA (Phase 9)

## Identity Review & Fact Verification Workflow
1. **Confirm Identity (`/businesses/{id}/identity`):** Review collected sources individually (`accepted`, `rejected`, `unreviewed`) to avoid mixing similarly named businesses in different cities.
2. **Extract Facts (`POST /businesses/{id}/facts/extract`):** With explicit user consent, Gemini extracts structured JSON facts strictly from **accepted, processed** sources; the server verifies every source ID, allowed field, verbatim evidence quote, and exact factual value.
3. **Detect Conflicts & Handle Missing Fields (`/businesses/{id}/facts`):** Deterministic PHP rules (`FactVerificationService`) flag differing single-value fields (phone formatting differences like spaces/dashes do not trigger false conflicts, while differing addresses/phones/comparable prices are flagged). Missing optional details can be added manually or omitted without inventing placeholders.
4. **Confirm & Finalize:** Owners confirm or reject candidates and approve the final dataset (`facts_confirmed_at`). Any source change, new research run, or fact edit invalidates stale approval until re-confirmed.

## AI Website Generation & Private Preview
1. **Generate (`/businesses/{id}/website/generate`):** Available once business identity and facts are confirmed and all source evidence remains valid. Owners optionally select uploaded photos for the gallery and grant AI consent.
2. **Controlled Planning & Themes:** Gemini selects a theme (`classic`, `professional`, or `modern`), section order, predefined headings, layouts, and confirmed fact IDs—never raw HTML or new business facts.
3. **Private Preview (`/websites/{id}/preview`):** Renders the standalone website (`hero`, `about`, `services`, `products`, `pricing`, `gallery`, `business_hours`, `location`, `contact`, `social_links`) for the authenticated owner only, serving selected private photos through an authorized owner-only route while leaving the site in `draft` status until Phase 8 publishing.

## Website Editor & Draft Synchronization
1. **Editor (`/websites/{id}/edit`):** Owners can switch themes (`classic`, `professional`, `modern`) without regenerating the site, show/hide optional sections (Hero remains required), reorder sections (`Move Up` / `Move Down`), add eligible missing sections, customize headings/layouts/item order from confirmed facts, and attach or remove private gallery photos (removed photos immediately lose preview access).
2. **Single-Section AI Regeneration (`POST /websites/{id}/sections/{section}/regenerate`):** With explicit consent and optional style preference (`concise`, `professional`, `detailed`), sends Gemini only confirmed facts relevant to that section and validates the response against `WebsiteSection` allowlists and `expected_section_hash` / transactional lock checks so unrelated sections and newer manual edits stay preserved.
3. **Draft Synchronization (`POST /websites/{id}/synchronize`):** When business facts change after generation, the draft shows an outdated warning and offers **"Update website with confirmed information"** once facts are finalized again—updating sections with current confirmed values while preserving theme, slug, ordering, and compatible layouts (and hiding sections that no longer have confirmed facts).

## Public Website Publishing & Production Readiness
1. **Publishing (`/sites/{slug}` via `POST /websites/{id}/publish`):** Validates current business identity, finalized facts, non-outdated `facts_hash`, visible Hero section, allowlisted theme/layouts, and explicit publication consent before storing a sanitized JSON snapshot in `websites.published_content` (no new Gemini API call required).
2. **Draft vs Published Isolation & Republishing:** Edits made after publishing update only the private draft and trigger an **"Unpublished changes"** indicator (`content_hash` comparison). The live site continues serving the last published snapshot at the same `slug` until the owner explicitly clicks **Publish Changes** (republish) or **Unpublish Website**.
3. **Unpublishing (`POST /websites/{id}/unpublish`):** Clears `published_content` and `published_at`, resets `status` to `draft`, deletes published image copies, and immediately returns HTTP `404` for `/sites/{slug}` and `/sites/{slug}/images/{token}` while preserving all editable draft sections and `slug`.
4. **Safe Public Image Delivery (`/sites/{slug}/images/{token}`):** Original private uploads (`storage/app/private/businesses/...`) are never exposed via `storage:link`. On publish, explicitly selected gallery photos are decoded and re-encoded through PHP GD to strip metadata and saved under private tokenized copies served only while active in `published_content`.
5. **Production Environment & Current Deployment Status:** Currently verified on **localhost** only (not yet accessible over the public internet). Production deployment requires PHP `>= 8.3` with `gd`, `fileinfo`, `pdo_mysql`, `curl`, `openssl`, `mbstring`, MySQL 8.0, `APP_ENV=production`, `APP_DEBUG=false`, valid `APP_KEY` and HTTPS `APP_URL`, HTTPS session cookies, web server root pointed to `public/`, persistent writable `storage/app/private`, `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`, `php artisan migrate --force`, and outbound HTTPS access to Gemini/Tavily.

## Local Setup

1. Clone the repository and enter the project directory:
   ```bash
   git clone <your-repository-url>
   cd ai-sitebuilder
   ```
2. Install PHP dependencies:
   ```bash
   composer install
   ```
3. Create your local environment file and generate an application key:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
4. Create a MySQL database named `ai_sitebuilder` and update `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `.env` with your local credentials.
5. Run database migrations:
   ```bash
   php artisan migrate
   ```
6. Install frontend dependencies and build assets:
   ```bash
   npm ci
   npm run build
   ```
7. Start the local development server:
   ```bash
   php artisan serve
   ```

## Testing

Run the automated test suite (configured in `phpunit.xml` to use an isolated SQLite in-memory database):

```bash
php artisan test
```
