# UptimeWatch

**Know when your website goes down.**

UptimeWatch is a self-hosted website uptime monitoring application designed for a single administrator. It provides a clean, maintainable foundation for monitoring multiple websites, detecting downtime, tracking uptime and response times, reviewing incident history, sending email and Telegram alerts, and generating uptime reports.

> **Current stage:** Stage 2 — Administrator Authentication (Laravel Sanctum SPA cookie-based single-administrator authentication, CLI admin provisioning, protected routes, and Stage 1 foundation).

## Technology Stack

### Frontend
- **React 19** + **TypeScript**
- **Vite** (dev server on port `5173`, proxying `/api` to `http://127.0.0.1:8000`)
- **Tailwind CSS v4** (`@tailwindcss/vite`)
- **React Router**
- **Axios**
- **TanStack Query**
- **Lucide React**
- **Recharts** (installed for upcoming monitoring visualizations)
- **Vitest** + **React Testing Library**
- **Oxlint** + **Prettier**

### Backend
- **Laravel 13** (PHP 8.3+)
- **MySQL** (`uptimewatch` database)
- **Laravel Eloquent**
- **Laravel Sanctum** (installed and prepared for future administrator authentication)
- **Laravel Database Queue** & **Laravel Scheduler** (prepared for future monitoring workers)
- **PHPUnit**

## Requirements

- **PHP** 8.3+ with `pdo_mysql` extension
- **Composer** 2.x
- **Node.js** 22+ and **npm**
- **MySQL** 8.0+ (running on `127.0.0.1:3306`)

## Installation

### 1. Backend setup

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Update `backend/.env` with your local MySQL credentials if they differ from the defaults (`DB_DATABASE=uptimewatch`, `DB_USERNAME=root`, empty password), ensure the `uptimewatch` database exists in MySQL, and run Laravel's initial migrations:

```bash
php artisan migrate
php artisan uptimewatch:create-admin
```

The `uptimewatch:create-admin` command interactively creates the single administrator account (prompting for name, email, and confirmed password securely) and prevents creating additional accounts.

### 2. Frontend setup

```bash
cd frontend
npm install
cp .env.example .env
```

`frontend/.env` defaults to:

```env
VITE_API_BASE_URL=/api/v1
```

## Development Commands

Start the Laravel API server (port `8000`):

```bash
cd backend
php artisan serve --host=127.0.0.1 --port=8000
```

In a second terminal, start the Vite frontend dev server (port `5173`):

```bash
cd frontend
npm run dev
```

Open `http://localhost:5173` in your browser. Requests to `/api/v1/health` are automatically proxied by Vite to `http://127.0.0.1:8000/api/v1/health`.

## Testing & Verification Commands

### Frontend

```bash
cd frontend
npm run typecheck      # TypeScript type checks (tsc -b)
npm run lint           # Oxlint checks
npm run format:check   # Prettier formatting check
npm run test           # Vitest + React Testing Library suite
npm run build          # Production build check
```

### Backend

```bash
cd backend
php artisan test       # PHPUnit feature & unit test suite
php artisan route:list # Inspect registered routes
```

## Documentation

- [Architecture Guide](docs/ARCHITECTURE.md)
- [Local Development Guide](docs/DEVELOPMENT.md)
- [API Reference](docs/API.md)
