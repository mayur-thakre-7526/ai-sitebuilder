# Technical Decisions

## Key Choices
- **Laravel and MySQL:** Laravel provides built-in routing, validation, Blade templating, migrations, queues, and testing conventions out of the box, while MySQL provides reliable relational storage for business records, extracted facts, website sections, and publishing metadata.
- **Blade instead of a separate SPA:** Rendering server-side Blade templates keeps the architecture simple, avoids maintaining a separate frontend API client and build pipeline, and supports clean public website rendering with strong SEO.
- **Tailwind CSS and vanilla JavaScript:** Tailwind CSS v4 (already bundled with Laravel 13 + Vite) speeds up responsive UI styling without external UI component libraries, and vanilla JavaScript keeps small UI interactions (such as navigation toggles and section editing controls) lightweight and easy to understand.
- **External credentials in `.env`:** Storing database passwords, application keys, and future Gemini/search API keys in `.env` (which is excluded by `.gitignore`) keeps secrets out of version control while `.env.example` documents safe placeholders.
- **Session authentication:** Built-in database-backed session authentication (`web` guard) was selected instead of token/API authentication (Sanctum, Passport, JWT) because AI SiteBuilder renders server-side Blade views on the same origin.
- **Custom login and registration forms:** Simple custom Blade forms and a single `AuthController` were implemented instead of installing Breeze or Jetstream so the codebase stays small, transparent, and free of unused scaffolding.
- **Authentication security controls:** Passwords are hashed with `Hash::make()` (and the `User` model's `hashed` cast), `auth` and `guest` middleware protect authenticated vs guest-only routes, `@csrf` tokens protect state-changing `POST` forms (including logout), sessions are regenerated on login/registration and invalidated on logout, and `RateLimiter` throttles repeated failed login attempts.
- **Separate `businesses` and `business_sources` tables:** Storing businesses in `businesses` and their links/files in `business_sources` models a clean one-to-many relationship so a single business can have any combination of websites, social links, Google Business URLs, documents, and photos tracked individually with per-source status.
- **Optional business details:** Business `name`, `city`, and `description` are nullable so users who only have a brochure PDF, photo, or social link can still start onboarding without the app inventing placeholder facts.
- **Private file storage and MySQL metadata:** Uploaded files are written to Laravel's private `local` disk (`storage/app/private/businesses/{id}/...`) with framework-generated filenames rather than storing raw binary blobs in MySQL or exposing files via `public/storage`. Only safe metadata (`original_name`, `file_path`, `mime_type`, `file_size`, `status`) is saved in MySQL.
- **Deferred source processing and strict upload allowlists:** External URL fetching, PDF/text extraction, and AI generation are separated from initial onboarding so uploads persist reliably before external API calls run. Only `PDF`, `TXT`, `CSV`, `JPG`, `JPEG`, `PNG`, and `WebP` verified by both extension and `fileinfo` MIME detection are accepted; executable/scriptable formats (`.php`, `.html`, `.svg`) are rejected.
- **Laravel HTTP Client over third-party AI SDKs:** Using Laravel's built-in `Http` client (`GeminiService`, `WebSearchService`, `SafeUrlFetcher`) keeps dependencies minimal, makes timeouts/retries explicit, and enables offline `Http::fake()` testing.
- **Gemini for PDFs and images; Tavily for web search:** Using Gemini multimodal `generateContent` handles scanned/formatted PDFs and business photos (signs, menus, cards) without extra OCR dependencies, while keeping web search in `WebSearchService` backed by **Tavily** (`POST https://api.tavily.com/search`). Tavily replaced Brave Search because Tavily provides free API credits without requiring a credit card, avoiding unnecessary cost while reusing the existing `WebSearchService` contract (`searchForBusiness()`).
- **Evidence remains unverified until user review:** Extracted text and Tavily search excerpts (stored without using Tavily's relevance score as a fact-verification confidence metric) remain unverified on `business_sources` until the owner confirms identity and reviews extracted facts.
- **Separate AI extraction from PHP conflict detection:** `FactExtractionService` uses Gemini structured JSON only to propose candidate facts tied to source IDs and verbatim quotes, while `FactVerificationService` runs deterministic PHP normalization and conflict rules (so phone formatting differences never trigger false conflicts, similarly formatted addresses are never auto-merged, and AI never decides which conflicting value wins).
- **Explicit identity confirmation for similarly named businesses:** Every `BusinessSource` starts as `identity_status = unreviewed`; users must explicitly accept sources belonging to their business before extraction runs, keeping evidence provenance intact on `business_facts`.
- **Owner confirmation, missing info omission & stale approval invalidation:** Missing optional fields are omitted rather than filled with dummy data, and `facts_confirmed_at` is automatically cleared whenever sources are re-researched, identity selections change, sources are deleted, source evidence becomes unsupported, or facts are modified.
- **Structured AI website planning with fact-ID references:** `WebsiteGenerationService` sends only deduplicated owner-confirmed facts to Gemini and validates a structured JSON plan (`theme`, `sections`, `heading_key`, `layout`, `fact_ids`). All rendered values are resolved server-side from MySQL facts and controlled Blade section partials—never raw AI-generated HTML/CSS/JS.
- **Separate `website_sections`, `facts_snapshot`, and SHA-256 `facts_hash`:** Storing sections as individual JSON rows enables future section editing and regeneration without overwriting the entire site, while `facts_snapshot` and `facts_hash` detect when confirmed business facts change after generation (flagging the draft preview as outdated and blocking stale mid-request saves).
- **Controlled private preview & explicit photo opt-in:** Generated websites start as `draft` with `published_content = null` and `published_at = null`. Uploaded business photos stay private unless explicitly selected by the owner and are served only through an authenticated owner-only image route.
- **Private storage retained & SSRF/prompt-injection defenses:** Uploaded files remain on the private `local` disk (`storage/app/private`). `SafeUrlFetcher` enforces HTTP/HTTPS-only, blocks localhost/private/metadata IPs and unsafe DNS/redirects, pins validated public IPs via `CURLOPT_RESOLVE`, bounds response sizes, and strips scripts/comments/hidden HTML; AI prompts explicitly instruct Gemini to ignore instructions embedded inside untrusted documents/images. Blocked social/login pages are never bypassed and instead offer an owner-only manual paste/screenshot fallback.
- **External API status & limitations:** Live `gemini-3.1-flash-lite` text/PDF/image/structured-JSON extraction, live Gemini website generation, and live Tavily web search were verified against MySQL persistence. Remaining limits include free-tier monthly API credits/rate caps (`HTTP 429`/`432`), owner confirmation not equating to independent third-party verification, and deferred Phase 7+ section editing, regeneration, and public publishing workflows.
- **Isolated database for automated tests:** Configuring `phpunit.xml` to use SQLite `:memory:` keeps automated tests fast and prevents test runs from modifying or wiping local MySQL development data.

## Scope Decisions
- Prioritize mandatory assignment features (business intake, document/link extraction, fact verification, AI content generation, section editing/regeneration, and publishing).
- Avoid unnecessary frameworks, heavy abstractions, and extra dependencies.
- Avoid custom domains and drag-and-drop visual page builders during the initial MVP in favor of structured, reliable templates.
- Defer password reset and email verification flows until core onboarding, AI generation, and publishing workflows are complete (no broken reset links are shown in the UI).

## Planned Architecture
*(The workflow below describes planned application behavior for upcoming phases; only the Laravel foundation, MySQL setup, base Blade layout, and landing page are implemented so far.)*

- Collect business information, links, documents, and photos from the user.
- Extract and store source-backed facts with clear provenance.
- Ask the user to confirm or resolve uncertain or conflicting information.
- Generate structured website content using AI strictly from verified facts.
- Render generated and edited content through controlled Blade templates.

## What's Next
- Website section editing and individual section regeneration
- Public website publishing at clean public URLs

*(This document will be updated as later phases are designed and implemented.)*
