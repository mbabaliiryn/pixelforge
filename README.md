# Pixelforge

Pixelforge is a Laravel application for generating images through the Pixelforge API and tracking their generation status and costs. It includes user registration and login, an admin report, webhook handling, and a command for reconciling generations if a webhook is missed. The interface is built with Vue, Inertia, and Vite.

## Requirements

- PHP 8.2 or newer and Composer
- Node.js 22 and pnpm 10.34.3 (the version specified in `package.json`)
- SQLite for local development, or MySQL for a shared/production database

## Local development

1. Install PHP dependencies and create your local environment file:

   ```sh
   composer install
   cp .env.example .env
   ```

2. Configure `.env` for local SQLite development by setting:

   ```dotenv
   DB_CONNECTION=sqlite
   DB_DATABASE=database/database.sqlite
   SESSION_SECURE_COOKIE=false
   ```

   The example environment file is configured for MySQL; change these values before running setup if you do not have a MySQL server.

3. Enable Corepack and activate the pnpm version used by the project:

   ```sh
   corepack enable
   corepack prepare pnpm@10.34.3 --activate
   ```

4. Run the project setup script. It generates the application key, creates and migrates the SQLite database, installs frontend dependencies, and builds the Vite assets:

   ```sh
   composer setup
   ```

5. (Optional) Configure the Pixelforge integration in `.env`:

   ```dotenv
   PIXELFORGE_BASE_URL=https://pixelforge.promptedit.dev/v1
   PIXELFORGE_API_KEY=your-api-key
   PIXELFORGE_WEBHOOK_SECRET=your-webhook-secret
   ADMIN_EMAILS=admin@example.com
   ```

   Set `PIXELFORGE_API_KEY` to enable API-backed pricing and image generation. Set the webhook secret to verify incoming Pixelforge webhooks. `ADMIN_EMAILS` is a comma-separated list of accounts that can access the admin report.

6. Start the Laravel and Vite development servers:

   ```sh
   composer dev
   ```

   Visit [http://localhost:8000](http://localhost:8000). Register an account to use the application.

## Tests

Run the test suite with:

```sh
composer test
```

## Docker

Build the production image from the repository root:

```sh
docker build -t pixelforge .
```

The image serves the application on port `10000`. It expects production configuration to be provided through environment variables, including `APP_KEY`, `APP_URL`, and MySQL connection settings (`DB_CONNECTION=mysql`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD`). Configure the Pixelforge API credentials as needed. Point it at a reachable MySQL database, then run `php artisan migrate --force` in the container before using the application.

## Generation reconciliation

Pixelforge webhooks update generation status when delivered. To poll for pending generations if webhook delivery is missed, run:

```sh
php artisan pixelforge:reconcile
```
