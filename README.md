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
- Supported onboarding inputs:
  - Optional basic details (`name`, `city`, `description`)
  - Valid `http://` / `https://` website URL, Google Business URL, and up to 5 social media links
  - Up to 5 documents (`PDF`, `TXT`, `CSV`, max `10 MB` each)
  - Up to 5 photos (`JPG`, `JPEG`, `PNG`, `WebP`, max `5 MB` each)
  - `25 MB` combined upload size limit stored privately on the `local` filesystem disk (`storage/app/private`)
- Automated foundation, authentication, business onboarding, and source research tests

*(Note: Fact verification, conflict resolution, AI website generation, section regeneration, public publishing, password reset, email verification, and live browser visual verification are not implemented/verified yet. Note for local PHP setup: ensure `upload_max_filesize` and `post_max_size` in `php.ini` exceed the 10 MB / 25 MB application limits if uploading larger test files.)*

## Source Processing & External APIs
- **Gemini Configuration:** Set `GEMINI_API_KEY` and `GEMINI_MODEL` (default `gemini-3.1-flash-lite`) in `.env`. Used via Laravel HTTP Client (`x-goog-api-key` header) for PDF and image extraction.
- **Brave Search Configuration:** Set `BRAVE_SEARCH_API_KEY` in `.env` (`X-Subscription-Token` header, `https://api.search.brave.com/res/v1/web/search`) for up to 2 bounded search queries (5 results each) per research run.
- **Supported Extraction Formats:** `TXT` and `CSV` (native PHP parsing), `PDF` and `JPG`/`JPEG`/`PNG`/`WebP` (Gemini multimodal input), and public `http://`/`https://` web pages (SSRF-guarded `SafeUrlFetcher` + PHP DOM).
- **Blocked Websites Fallback:** Social/Google Business profiles that return HTTP 401/403/429, login gates, or CAPTCHAs are marked `blocked` cleanly without bypassing restrictions; owners can paste text or upload a screenshot manually.
- **Consent & Privacy:** External processing requires explicit user consent before sending uploaded documents/images to Gemini or business name/city to Brave Search. All extracted outputs remain unverified evidence until Phase 5.

## Planned Features
- Business information collection
- Document and image extraction
- Web research
- Business fact verification
- AI website generation
- Website editing
- Section regeneration
- Public website publishing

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
