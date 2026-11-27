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
- Protected user dashboard (`GET /dashboard`) with `auth` and `guest` route middleware
- Automated foundation and authentication tests

*(Note: Password reset, email verification, and live browser visual verification across viewport widths are not implemented/verified yet.)*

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
