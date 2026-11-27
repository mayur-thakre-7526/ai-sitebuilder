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
- **Deferred source processing and strict upload allowlists:** External URL fetching, PDF/text extraction, and AI generation are deferred to the next phase so onboarding validates and persists inputs reliably first (`status = pending`, `extracted_text = null`). Only `PDF`, `TXT`, `CSV`, `JPG`, `JPEG`, `PNG`, and `WebP` verified by both extension and `fileinfo` MIME detection are accepted; executable/scriptable formats (`.php`, `.html`, `.svg`) are rejected.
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
- Source collection processing (URL fetching and document text extraction)
- Web research and fact verification
- AI website generation
- Website editing and publishing

*(This document will be updated as later phases are designed and implemented.)*
