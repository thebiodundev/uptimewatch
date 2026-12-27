# Contributing to UptimeWatch

Thank you for your interest in contributing to UptimeWatch!

## Development Setup

1. Fork and clone the repository:
   ```bash
   git clone https://github.com/thebiodundev/uptimewatch.git
   cd uptimewatch
   ```
2. Follow the setup steps in [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) to configure the Laravel backend (`backend/`), React frontend (`frontend/`), and local MySQL database.
3. Create a feature or fix branch from `main`:
   ```bash
   git checkout -b feat/your-change
   ```

## Coding Standards

- **Backend (Laravel / PHP):**
  - Follow PSR-12 and existing Laravel conventions (Form Requests, API Resources, dedicated Service classes, queued Jobs with `WithoutOverlapping`).
  - Never disable SSRF validation, TLS verification, CSRF protection, or authentication middleware.
  - Keep database queries indexed and bounded (avoid N+1 queries and unbounded `get()` calls on check histories).
- **Frontend (React / TypeScript / Tailwind CSS v4):**
  - Maintain strict TypeScript types (no `any`).
  - Use the semantic theme tokens in `frontend/src/styles/theme.css` so both Light and Dark themes remain consistent.
  - Ensure all pages remain responsive at desktop (`1440px`) and mobile (`390px`) with zero horizontal overflow.

## Verification Checklist Before Opening a PR

Run all quality gates locally:

```bash
# Backend tests
cd backend && php artisan test

# Frontend typecheck, lint, formatting, unit tests, and build
cd frontend
npm run typecheck
npm run lint
npm run format:check
npm run test
npm run build
```

## Pull Request Guidelines

- Keep PRs focused on a single bug fix, improvement, or feature.
- Add or update PHPUnit and/or Vitest tests covering your changes.
- Update relevant documentation under `docs/` when changing APIs, environment variables, or architecture.
- Never commit `.env` files, credentials, API keys, or local database dumps.
