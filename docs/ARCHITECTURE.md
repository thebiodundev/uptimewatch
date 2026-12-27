# UptimeWatch Architecture

This document describes the Stage 1 foundation architecture of **UptimeWatch** and outlines how upcoming monitoring, alerting, and scheduling stages will fit cleanly into it.

## High-Level Topology

```
Browser (http://localhost:5173)
  │
  ├─ React + TypeScript SPA (Vite)
  │    └─ Axios + TanStack Query -> /api/v1/*
  │
  ▼ (Vite dev proxy in local dev / reverse proxy in VPS production)
Laravel 13 API (http://127.0.0.1:8000)
  │
  ├─ Versioned REST endpoints (/api/v1)
  ├─ Laravel Sanctum (prepared for single-admin SPA auth)
  └─ MySQL database (`uptimewatch`)
```

UptimeWatch is designed for **a single administrator** running a self-hosted instance—developed locally on macOS and deployed later to a Linux VPS behind a reverse proxy (such as Nginx or Caddy).

---

## Frontend Architecture

The frontend lives in `frontend/` and is built with React, TypeScript, Vite, and Tailwind CSS v4.

### Directory Layout

```text
frontend/src/
├── assets/          # Static brand and image assets
├── components/
│   ├── ui/          # Reusable UI primitives (Button, Card, Badge, BrandLogo, ThemeToggle, ApiStatusCard)
│   └── layout/      # Application shell (AppShell, Header, Footer, ThemeProvider)
├── hooks/           # Custom hooks (useTheme, useHealthStatus)
├── lib/             # Core singletons & infrastructure (apiClient, queryClient, theme utilities)
├── pages/           # Route-level views (WelcomePage, NotFoundPage)
├── routes/          # React Router route definitions (AppRoutes)
├── services/        # Typed API service functions (healthService)
├── styles/          # Theme custom properties (theme.css) and Tailwind v4 entry (globals.css)
├── types/           # Shared TypeScript interfaces and type definitions
├── utils/           # Pure helpers (cn, formatApiError)
├── App.tsx          # Root provider composition (QueryClientProvider, ThemeProvider, BrowserRouter)
└── main.tsx         # Application mount point
```

### Data Fetching & HTTP Layer

- **Axios (`src/lib/apiClient.ts`)** provides a centralized HTTP client configured with `VITE_API_BASE_URL` (default `/api/v1`), JSON headers, and a 10-second timeout.
- **Services (`src/services/`)** isolate endpoint paths and response validation from React components.
- **TanStack Query (`src/lib/queryClient.ts` + `src/hooks/`)** manages loading, error, caching, and refetch states cleanly without ad-hoc `useEffect` fetch boilerplate.

### Theme System

- Semantic color tokens are defined once as CSS custom properties in `src/styles/theme.css` for `:root` / `[data-theme="light"]` and `[data-theme="dark"]` / `.dark`.
- `src/styles/globals.css` maps those CSS variables into Tailwind CSS v4 `@theme inline` tokens so components never scatter hardcoded hex colors.
- An inline blocking script in `frontend/index.html` reads `localStorage` (`uptimewatch-theme`) or falls back to `prefers-color-scheme` and sets `data-theme`, `.dark`, and `color-scheme` before first paint to prevent any flash of the wrong theme.
- `ThemeProvider` and `useTheme` synchronize state, persist explicit user changes to `localStorage`, and respond to OS color-scheme changes when no manual override is stored.

---

## Backend Architecture

The backend lives in `backend/` and preserves the standard Laravel 13 directory structure.

### Key Configuration

- **Versioned API routing (`backend/bootstrap/app.php`)**: `withRouting()` registers `routes/api.php` with `apiPrefix: 'api/v1'`.
- **Controllers (`backend/app/Http/Controllers/Api/V1/`)**: Version-namespaced controllers keep endpoint logic modular (starting with invokable `HealthController`).
- **JSON error handling (`backend/bootstrap/app.php`)**: Requests under `api/*` always render consistent JSON error responses (`404`, `405`, `401`, `403`, `422`, `500`) and never expose database credentials, environment variables, secrets, or internal server configuration.
- **Authentication (`Laravel Sanctum SPA Cookies`)**: `$middleware->statefulApi()` enables encrypted HTTP-only `SameSite=Lax` cookie sessions and CSRF protection across `/sanctum/csrf-cookie` and `/api/v1/auth/*`. Login is protected by the `throttle:login` rate limiter and regenerates the session ID on success; logout invalidates the session and rotates the CSRF token. Administrator provisioning is CLI-only via `php artisan uptimewatch:create-admin`, which enforces the single-administrator constraint.

---

## API Conventions

- Base prefix: `/api/v1`
- Format: UTF-8 JSON (`Accept: application/json`, `Content-Type: application/json`)
- Versioning: URI prefix (`/api/v1/...`), allowing future breaking changes without disrupting existing clients
- Security: Public endpoints expose only strictly necessary non-sensitive metadata; unexpected errors return generic messages

See [API.md](API.md) for endpoint details.

---

## Database Approach

UptimeWatch uses **MySQL** (`uptimewatch`) via Laravel Eloquent and migrations.

### Stage 1 Tables (Laravel Standard Initial Migrations Only)

- `users` (plus `password_reset_tokens` and `sessions`)
- `cache` (plus `cache_locks`)
- `jobs` (plus `job_batches` and `failed_jobs`)
- `personal_access_tokens`

### Planned Tables (Future Stages)

No monitoring-specific tables exist in Stage 1. Future stages will introduce migrations for:

- `users` (single administrator account configuration)
- `monitors` (configured websites, check intervals, timeouts, expected status codes)
- `monitor_checks` (time-series check results, HTTP status, response time in ms)
- `incidents` (downtime windows, start/resolution timestamps, root cause summary)
- `notification_settings` (email and Telegram alert configuration)
- `notification_logs` (delivery history and error tracking for alerts)
- `settings` (application-wide operational settings)

---

## Future Monitoring Worker, Queue, and Scheduler Architecture

Later stages will build on Laravel's built-in queue and scheduler primitives without requiring external brokers like Redis for a single-server deployment:

1. **Laravel Scheduler (`routes/console.php` + system cron `* * * * * php artisan schedule:run`)**:
   - Runs every minute to identify due monitors based on their configured check interval and dispatches check jobs.
   - Runs periodic maintenance tasks (pruning old check history, generating scheduled uptime summaries).
2. **Laravel Database Queue (`QUEUE_CONNECTION=database`)**:
   - Decouples HTTP probing and notification delivery from web requests.
   - Dedicated `php artisan queue:work` worker processes (managed by `systemd` or `supervisor` on the Linux VPS) execute HTTP uptime checks concurrently and dispatch email/Telegram notifications when monitor states transition between `up` and `down`.
3. **Incident State Machine**:
   - Consecutive failed checks open an incident record and trigger alert jobs; subsequent recovery closes the incident and triggers a recovery alert.
