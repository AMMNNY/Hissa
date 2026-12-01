<p align="center"><img src="docs/images/hissa-mark.svg" width="66" alt="Hissa house mark"></p>

<h1 align="center">Hissa · حصة</h1>
<p align="center"><strong>A bilingual fractional real estate investing simulator</strong><br>
Orange Coding Academy graduation project by Ayman Zahran</p>

<p align="center">
  <img alt="React 18" src="https://img.shields.io/badge/React-18-087852">
  <img alt="Laravel 13" src="https://img.shields.io/badge/Laravel-13-087852">
  <img alt="MariaDB and MySQL" src="https://img.shields.io/badge/Database-MariaDB%20%2F%20MySQL-064535">
  <img alt="Arabic and English" src="https://img.shields.io/badge/Languages-AR%20%2F%20EN-064535">
</p>

> Hissa is an educational simulator. Wallet deposits, withdrawals, property share trades, and distributions use simulated balances. There is no payment gateway or real property ownership.

![Hissa portfolio showcase cover](docs/images/portfolio-cover.png)

## Overview

Understanding a full property investment usually means comparing purchase prices, income, fees, and ownership terms. Hissa turns that process into a role-based workflow. An owner submits a property for verification, an investor purchases a number of whole shares, and an admin reviews the documents and financial events. Each share represents a fraction of the simulated property. The investor can see how much was invested, what was paid out, and how a resale changes ownership.

## What you can do

| Role | Implemented workflows |
| --- | --- |
| Investor | Browse approved properties, switch between cards and map, buy primary shares, list owned shares for resale, buy from other investors, review holdings and performance, and request withdrawals. |
| Property owner | Create and edit properties, set coordinates, upload images and ownership documents, follow listing status and primary investments, report rental income or a final sale, and manage wallet activity. |
| Admin | Review property verification, manage review queues for rental income and sales, distribute proceeds, review and process withdrawals, and inspect users and investments. |

**Financial workflows.** Wallets show available, reserved, and total balances. Secondary listings reserve shares while the seller retains ownership. A completed fill transfers shares and wallet funds in one database transaction. Pending withdrawals reserve funds, and processing debits the wallet once. Rental and sale payouts use ownership at their respective eligibility dates. The investor dashboard separates estimated returns, proceeds, recovered capital, and realized profit or loss.

**Access and interface.** Laravel Sanctum protects the API with role checks. The frontend supports English LTR and Arabic RTL in the localized flows. React Leaflet displays property coordinates with OpenStreetMap attribution. The optional Hissa assistant runs locally with Ollama and uses a supported set of project topics and answers.

## Screenshots

![Actual Hissa landing page captured from the local demo](docs/images/landing.jpg)

| Marketplace | Property details |
| --- | --- |
| [![Approved listings](docs/images/marketplace.jpg)](docs/images/marketplace.jpg) | [![Whole-share purchase experience](docs/images/property-detail.jpg)](docs/images/property-detail.jpg) |

| Investor dashboard | Owner dashboard · tablet |
| --- | --- |
| [![Holdings and investment performance](docs/images/investor.jpg)](docs/images/investor.jpg) | [![Owner dashboard at tablet width](docs/images/owner.jpg)](docs/images/owner.jpg) |

| Admin dashboard | Arabic RTL · mobile |
| --- | --- |
| [![Admin dashboard and review queues](docs/images/admin.jpg)](docs/images/admin.jpg) | [![Arabic marketplace at mobile width](docs/images/mobile-rtl.jpg)](docs/images/mobile-rtl.jpg) |

The screenshots use the fictional development dataset.

[Responsive device showcase](docs/images/portfolio-devices.png) · [Product workflows](docs/images/portfolio-flows.png) · [Technical highlights](docs/images/portfolio-features.png)

## Stack

React, React Router, Vite, React Leaflet, Laravel, Eloquent, Sanctum, MySQL/MariaDB, BCMath, and PHPUnit. Ollama is optional.

## Architecture

```mermaid
flowchart LR
    U["Investor · Owner · Admin"] --> R["React 18 + Vite"]
    R -->|"JSON REST / Sanctum token"| A["Laravel 13 API"]
    A -->|"Eloquent transactions and row locks"| D[("MySQL / MariaDB")]
    A --> S["Private storage · ownership documents and evidence"]
    A -. optional .-> O["Ollama · local assistant"]
    R --> M["Leaflet · OpenStreetMap"]
    A --> P["Photon · address lookup"]
```

### Core database relationships

```mermaid
erDiagram
    USERS ||--o| WALLETS : has
    USERS ||--o{ PROPERTIES : owns
    USERS ||--o{ INVESTMENTS : purchases
    USERS ||--o{ SHARE_LOTS : acquires
    PROPERTIES ||--o{ PROPERTY_IMAGES : has
    PROPERTIES ||--o{ PROPERTY_DOCUMENTS : has
    PROPERTIES ||--o{ INVESTMENTS : issues
    PROPERTIES ||--o{ PROPERTY_REVENUES : reports
    PROPERTIES ||--o| PROPERTY_SALES : records
    PROPERTIES ||--o{ SHARE_LOTS : represents
    INVESTMENTS o|--o| SHARE_LOTS : originates
    SHARE_LOTS ||--o{ SHARE_LISTINGS : reserves
    SHARE_LISTINGS ||--o{ SHARE_TRADES : fills
    SHARE_LOTS ||--o{ SHARE_TRADES : supplies
    SHARE_TRADES o|--|| SHARE_LOTS : creates
    WALLETS ||--o{ TRANSACTIONS : records
    WALLETS ||--o{ WITHDRAWAL_REQUESTS : reserves
    USERS ||--o{ PROFIT_DISTRIBUTIONS : receives
    PROPERTY_REVENUES o|--o{ PROFIT_DISTRIBUTIONS : allocates
    PROPERTY_SALES o|--o{ PROFIT_DISTRIBUTIONS : allocates
    TRANSACTIONS ||--o| PROFIT_DISTRIBUTIONS : settles
```

Ledger references are polymorphic. Framework infrastructure tables are omitted from the diagram.

### Main API routes

All paths below are relative to `/api`. Protected routes use `Authorization: Bearer <token>`. Financial submission routes require an `Idempotency-Key` UUID.

| Scope | Routes |
| --- | --- |
| Public | `POST /register`, `POST /login`, `GET /featured-properties` |
| Account | `GET /user`, `POST /logout`, `GET /notifications`, `POST /chatbot` |
| Marketplace | `GET /marketplace`, `GET /marketplace/{property}`, `POST /marketplace/{property}/purchases` |
| Secondary market | `GET /share-listings`, `POST /share-listings`, `GET /share-listings/{listing}`, `DELETE /share-listings/{listing}`, `POST /share-listings/{listing}/purchase` |
| Portfolio | `GET /portfolio`, `GET /portfolio/{property}`, `GET /portfolio/holdings`, `GET /portfolio/performance` |
| Wallet | `GET /wallet`, `GET /wallet/transactions`, `GET /wallet/withdrawals`, `POST /wallet/deposits`, `POST /wallet/withdrawals` |
| Owner | `GET /owner/dashboard`, `GET /owner/properties`, `POST /owner/properties`, `PATCH /owner/properties/{property}`, property image, document, revenue, and sale routes |
| Admin | `GET /admin/dashboard`, `GET /admin/property-verifications`, `PATCH /admin/property-verifications/{property}`, review and distribution routes under `/admin/revenues`, `/admin/sales`, and processing under `/admin/withdrawals` |

Run `php artisan route:list --path=api` for the complete endpoint inventory.

## Run locally

**Prerequisites** · PHP 8.4.1 or newer (verified on 8.5), Composer 2, Node.js 22 or newer, npm, and MySQL or MariaDB. Enable the PHP PDO MySQL and BCMath extensions. Ollama is optional.

### Backend

From the repository root:

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Create an empty local database named `hissa_local` and configure the matching `DB_*` settings in `backend/.env`. Run:

```bash
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8000
```

PowerShell users can replace `cp .env.example .env` with `Copy-Item .env.example .env`.

### Frontend

In a second terminal:

```bash
cd frontend
cp .env.example .env
npm ci
npm run dev
```

Open the **Local** URL printed by Vite, usually `http://localhost:5173`. The example config proxies `/api` to port 8000. The frontend production build is `npm run build`.

### Safe local demo

Use a dedicated empty development database. Fill `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`, and `DEMO_PASSWORD` in the local backend `.env`. Choose your own unique local passwords. Use an address such as `admin@hissa-demo.test` for the admin and a demo password of at least 12 characters. Then run:

```bash
php artisan db:seed --class=DemoSeeder
```

The seeder creates fictional listings, transactions, and paperwork for local development. Use `yousef.haddad@hissa-demo.test` as an investor, `lina.alkhatib@hissa-demo.test` as a property owner, and the configured admin email for the admin dashboard. Investor and owner accounts use the local `DEMO_PASSWORD`. For a two-investor resale demo, buy from the listing with `mariam.alnajjar@hissa-demo.test` after the seller creates it. Listing and withdrawal operations use simulated balances.

For the optional chatbot, run Ollama separately and provide the local `OLLAMA_URL` and installed `OLLAMA_MODEL` in `backend/.env`. The assistant is optional for the investment workflow.

### Backend tests

The suite uses the dedicated MySQL database `hissa_auth_test`. Create that empty database first. From `backend`, apply its migrations by overriding only the database name for the migration:

```bash
DB_DATABASE=hissa_auth_test php artisan migrate
php artisan test
```

In PowerShell set `$env:DB_DATABASE = 'hissa_auth_test'` before migrating, then run `Remove-Item Env:DB_DATABASE` before testing. Confirm the database name before migrating.

## Figma

- [Portfolio Showcase](https://www.figma.com/design/T6jEuC23NprLPce0lLWH9A)
- [UI/UX Design & Design System](https://www.figma.com/design/6vF3n5LrHWbhpjIoTpikos)

## Developer

**Ayman Zahran** · Junior Full-Stack Developer and Orange Coding Academy trainee. Hissa is my graduation project and demonstrates work across a React interface, a Laravel API, a relational database, and financial workflow tests.

[GitHub · AMMNNY](https://github.com/AMMNNY)
