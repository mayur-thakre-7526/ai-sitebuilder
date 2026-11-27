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
- Automated foundation, authentication, onboarding, research, fact verification, and website generation tests

*(Note: Website editing, section regeneration, public publishing, password reset, email verification, and live browser visual verification are not implemented/verified yet. Business fact confirmation represents owner approval of source-backed evidence, not independent third-party verification. Note for local PHP setup: ensure `upload_max_filesize` and `post_max_size` in `php.ini` exceed the 10 MB / 25 MB application limits if uploading larger test files.)*

## Source Processing & External APIs
- **Gemini Configuration:** Set `GEMINI_API_KEY` and `GEMINI_MODEL` (default `gemini-3.1-flash-lite`) in `.env`. Used via Laravel HTTP Client (`x-goog-api-key` header) for PDF/image extraction and structured website planning.
- **Tavily Web Search Configuration:** Set `TAVILY_API_KEY` in `.env` (`Authorization: Bearer` header, `POST https://api.tavily.com/search` with `search_depth: basic` and `include_answer: false`) for up to 2 bounded queries (max 5 results each) per research run. Free-tier Tavily plans have monthly credit and rate limits (`HTTP 429` / `432`), so queries are bounded and deduplicated.
- **Supported Extraction Formats:** `TXT` and `CSV` (native PHP parsing), `PDF` and `JPG`/`JPEG`/`PNG`/`WebP` (Gemini multimodal input), and public `http://`/`https://` web pages (SSRF-guarded `SafeUrlFetcher` + PHP DOM).
- **Blocked Websites Fallback:** Social/Google Business profiles that return HTTP 401/403/429, login gates, or CAPTCHAs are marked `blocked` cleanly without bypassing restrictions; owners can paste text or upload a screenshot manually.
- **Partial Failure Handling:** Each source runs independently outside long database transactions; if one source or search query fails or returns empty results, previously saved sources/results remain preserved and failed sources can be retried individually.
- **Consent & Privacy:** External processing requires explicit server-validated user consent before sending uploaded documents/images to Gemini or business name/city to Tavily. All extracted outputs remain unverified evidence until Phase 5.

## Planned Features
- Website editing
- Section regeneration
- Public website publishing

## Identity Review & Fact Verification Workflow
1. **Confirm Identity (`/businesses/{id}/identity`):** Review collected sources individually (`accepted`, `rejected`, `unreviewed`) to avoid mixing similarly named businesses in different cities.
2. **Extract Facts (`POST /businesses/{id}/facts/extract`):** With explicit user consent, Gemini extracts structured JSON facts strictly from **accepted, processed** sources; the server verifies every source ID, allowed field, verbatim evidence quote, and exact factual value.
3. **Detect Conflicts & Handle Missing Fields (`/businesses/{id}/facts`):** Deterministic PHP rules (`FactVerificationService`) flag differing single-value fields (phone formatting differences like spaces/dashes do not trigger false conflicts, while differing addresses/phones/comparable prices are flagged). Missing optional details can be added manually or omitted without inventing placeholders.
4. **Confirm & Finalize:** Owners confirm or reject candidates and approve the final dataset (`facts_confirmed_at`). Any source change, new research run, or fact edit invalidates stale approval until re-confirmed.

## AI Website Generation & Private Preview
1. **Generate (`/businesses/{id}/website/generate`):** Available once business identity and facts are confirmed and all source evidence remains valid. Owners optionally select uploaded photos for the gallery and grant AI consent.
2. **Controlled Planning & Themes:** Gemini selects a theme (`classic`, `professional`, or `modern`), section order, predefined headings, layouts, and confirmed fact IDs—never raw HTML or new business facts.
3. **Private Preview (`/websites/{id}/preview`):** Renders the standalone website (`hero`, `about`, `services`, `products`, `pricing`, `gallery`, `business_hours`, `location`, `contact`, `social_links`) for the authenticated owner only, serving selected private photos through an authorized owner-only route while leaving the site in `draft` status until Phase 7 publishing.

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
