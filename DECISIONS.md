# Technical Decisions

## Key Choices
- **Laravel and MySQL:** Laravel provides built-in routing, validation, Blade templating, migrations, queues, and testing conventions out of the box, while MySQL provides reliable relational storage for business records, extracted facts, website sections, and publishing metadata.
- **Blade instead of a separate SPA:** Rendering server-side Blade templates keeps the architecture simple, avoids maintaining a separate frontend API client and build pipeline, and supports clean public website rendering with strong SEO.
- **Tailwind CSS and vanilla JavaScript:** Tailwind CSS v4 (already bundled with Laravel 13 + Vite) speeds up responsive UI styling without external UI component libraries, and vanilla JavaScript keeps small UI interactions (such as navigation toggles and section editing controls) lightweight and easy to understand.
- **External credentials in `.env`:** Storing database passwords, application keys, and future Gemini/search API keys in `.env` (which is excluded by `.gitignore`) keeps secrets out of version control while `.env.example` documents safe placeholders.
- **Isolated database for automated tests:** Configuring `phpunit.xml` to use SQLite `:memory:` keeps automated tests fast and prevents test runs from modifying or wiping local MySQL development data.

## Scope Decisions
- Prioritize mandatory assignment features (business intake, document/link extraction, fact verification, AI content generation, section editing/regeneration, and publishing).
- Avoid unnecessary frameworks, heavy abstractions, and extra dependencies.
- Avoid custom domains and drag-and-drop visual page builders during the initial MVP in favor of structured, reliable templates.

## Planned Architecture
*(The workflow below describes planned application behavior for upcoming phases; only the Laravel foundation, MySQL setup, base Blade layout, and landing page are implemented so far.)*

- Collect business information, links, documents, and photos from the user.
- Extract and store source-backed facts with clear provenance.
- Ask the user to confirm or resolve uncertain or conflicting information.
- Generate structured website content using AI strictly from verified facts.
- Render generated and edited content through controlled Blade templates.

## What's Next
- Authentication
- Business onboarding
- Source collection and verification
- AI generation
- Website editing and publishing

*(This document will be updated as later phases are designed and implemented.)*
