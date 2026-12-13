<div align="center">

# NexaPlant MES — Industrial Manufacturing Execution System

**Obsidian Slate & Teal SCADA-inspired Manufacturing Execution System built with PHP 8.2 (PDO), MariaDB, HTML5, CSS3, and Vanilla JavaScript.**

[![NexaPlant MES CI](https://github.com/chairambahadur94-ship-it/Car-Wash/actions/workflows/ci.yml/badge.svg)](https://github.com/chairambahadur94-ship-it/Car-Wash/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)
![MariaDB](https://img.shields.io/badge/MariaDB-10.4%2B-003545?style=for-the-badge&logo=mariadb&logoColor=white)
![PDO](https://img.shields.io/badge/Database-PDO%20Prepared%20Statements-14B8A6?style=for-the-badge)
![XAMPP](https://img.shields.io/badge/Server-XAMPP%20Ready-FB7A24?style=for-the-badge&logo=xampp&logoColor=white)
![Zero Dependencies](https://img.shields.io/badge/Frontend-HTML5%20%7C%20CSS3%20%7C%20Vanilla%20JS-22C55E?style=for-the-badge)

</div>

<p align="center">
  <img src="docs/screenshots/dashboard.png" alt="NexaPlant MES — Live Operations Hub (3x2 Bento & SCADA Telemetry)" width="100%">
</p>

## Table of Contents

- [Overview](#overview)
- [Visual Showcase](#visual-showcase)
- [Core Modules & Features](#core-modules--features)
- [Role-Based Access Control (RBAC)](#role-based-access-control-rbac)
- [Database Architecture](#database-architecture-nexaplant_mes)
- [Security Controls](#security-controls)
- [Quick Start (XAMPP)](#quick-start-xampp)
- [Project Structure](#project-structure)
- [Automated CI & Verification](#automated-ci--verification)
- [Documentation Guides](#documentation-guides)

---

## Overview

**NexaPlant MES** is a full-stack Manufacturing Execution System designed for aerospace, EV, and precision shop-floor operations. It provides a 3×2 Bento KPI Operations Hub, live SVG telemetry charts, equipment fleet management, work order scheduling, ACID-safe shift production tracking, breakdown/downtime resolution, SQL-aggregated reports with CSV export, and role-based user administration.

It runs locally on **XAMPP** with **zero external frameworks, CDNs, or paid services**.

---

## Visual Showcase

| 3D Split-Panel Industrial Login | Work Orders & Progress Tracking |
| :---: | :---: |
| ![NexaPlant MES Login](docs/screenshots/login.png) | ![NexaPlant MES Work Orders](docs/screenshots/work-orders.png) |

| SQL-Aggregated Reports & CSV Export |
| :---: |
| ![NexaPlant MES Analytics & CSV](docs/screenshots/reports.png) |

---

## Core Modules & Features

- **Operations Hub (`smartfactory/dashboard/index.php`)**:
  - **3×2 Bento KPI Grid** (Overall Production, Active/Running Machines, Completed Work Orders, Rejected Production, Under Maintenance, Active Downtime) calculated live from MariaDB.
  - Interactive offline-safe SVG **Fleet Status** donut gauge and **Production Trend** area chart with hover tooltips.
  - Built-in **Dark Mode & Light Mode** switcher (`localStorage`-persisted) and responsive mobile drawer navigation.
- **Equipment Fleet (`smartfactory/machines/`)**: Full CRUD, search & status filtering, inline quick status switcher, and foreign-key protected deletion.
- **Work Orders (`smartfactory/work_orders/`)**: Auto-generated unique order numbers (`WO-YYYYMMDD-XXXX`), machine & operator assignment, live completion progress bars, rejected unit tracking, and `completed_quantity <= quantity` enforcement.
- **Shift Output (`smartfactory/production/`)**: Atomic InnoDB transactions (`beginTransaction()` + `SELECT ... FOR UPDATE`) that log produced/rejected units, update order progress, auto-complete finished orders, block over-limit entries, and prevent duplicate submissions with one-time nonces.
- **Equipment Alerts (`smartfactory/downtime/`)**: Report active or historical breakdowns, automatically transition machines to `Maintenance`, resolve incidents with duration calculation, and restore machines to `Active`.
- **Analytics & CSV (`smartfactory/reports/`)**: 7 SQL-aggregated reports (Daily, Weekly, Monthly Production, Rejected Products, Machine Performance, Downtime History, Work Order Completion) with visual bar charts, date filtering, and formula-injection-safe CSV export.
- **Team & Roles (`smartfactory/users/`)**: Admin user directory, bcrypt password hashing, role assignment (`Admin`, `Supervisor`, `Operator`), and safe deletion.

---

## Role-Based Access Control (RBAC)

| Module / Action | Admin | Supervisor | Operator |
|---|:---:|:---:|:---:|
| Operations Hub (Dashboard) | ✅ | ✅ | ✅ |
| View Equipment & Work Orders | ✅ | ✅ | ✅ |
| Create / Edit / Delete Equipment | ✅ | ✅ | ❌ |
| Create / Edit / Delete Work Orders | ✅ | ✅ | ❌ |
| Log Shift Output & View History | ✅ | ✅ | ✅ |
| Report & Resolve Equipment Alerts | ✅ | ✅ | ✅ |
| Analytics & CSV Export | ✅ | ✅ | ❌ |
| Team & Roles (User Management) | ✅ | ❌ | ❌ |

---

## Database Architecture (`nexaplant_mes`)

5 normalized InnoDB tables connected by **6 foreign-key constraints** (`smartfactory/database/schema.sql`):

```mermaid
erDiagram
    USERS ||--o{ WORK_ORDERS : "assigned_operator (SET NULL)"
    USERS ||--o{ PRODUCTION_LOGS : "recorded_by (SET NULL)"
    USERS ||--o{ DOWNTIME_LOGS : "recorded_by (SET NULL)"
    MACHINES ||--o{ WORK_ORDERS : "machine_id (RESTRICT)"
    MACHINES ||--o{ DOWNTIME_LOGS : "machine_id (RESTRICT)"
    WORK_ORDERS ||--o{ PRODUCTION_LOGS : "work_order_id (CASCADE)"

    USERS {
        int id PK
        varchar name
        varchar email UK
        varchar password
        enum role
        timestamp created_at
    }
    MACHINES {
        int id PK
        varchar machine_name
        varchar machine_code UK
        varchar machine_type
        enum status
        varchar location
        timestamp created_at
    }
    WORK_ORDERS {
        int id PK
        varchar order_number UK
        varchar product_name
        int quantity
        int completed_quantity
        int machine_id FK
        int assigned_operator FK
        enum priority
        enum status
        date start_date
        date due_date
    }
    PRODUCTION_LOGS {
        int id PK
        int work_order_id FK
        int produced_quantity
        int rejected_quantity
        text notes
        int recorded_by FK
        timestamp created_at
    }
    DOWNTIME_LOGS {
        int id PK
        int machine_id FK
        varchar reason
        text description
        datetime start_time
        datetime end_time
        enum status
        int recorded_by FK
    }
```

---

## Security Controls

| Layer | Implementation |
|---|---|
| **SQL Injection Prevention** | 100% PDO prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`) |
| **Password Security** | `password_hash(..., PASSWORD_DEFAULT)` (bcrypt) & `password_verify()` |
| **Session Security** | `httponly`, `samesite=Lax`, `use_strict_mode=1`, `session_regenerate_id(true)`, 30-min idle timeout, `session_destroy()` + cookie expiry on logout |
| **CSRF Protection** | Cryptographic per-session tokens (`random_bytes(32)`) verified via `hash_equals()`; missing/invalid tokens return `HTTP 403` |
| **Brute-Force Protection** | 60-second lockout after 5 consecutive failed login attempts |
| **XSS & Header Hardening** | Output escaped via `e()` (`htmlspecialchars`), `Content-Security-Policy`, `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Permissions-Policy`, `Cache-Control: no-store` |
| **Server-Side RBAC** | `require_login()` and `require_role()` enforced on every route and CSV export |
| **Setup Protection** | `setup.php` automatically locks (`HTTP 403`) once an Admin account exists |

---

## Quick Start (XAMPP)

1. **Clone the repository** and copy `smartfactory/` into your XAMPP web root:
   ```bash
   git clone https://github.com/chairambahadur94-ship-it/Car-Wash.git
   ```
   Copy `Car-Wash/smartfactory/` to:
   ```text
   C:\xampp\htdocs\smartfactory\
   ```
2. Open **XAMPP Control Panel** and start **Apache** and **MySQL (MariaDB)**.
3. **Initialize the database** (choose either option):
   - **Option A (Automatic):** Open `http://localhost/smartfactory/setup.php` in your browser.
   - **Option B (phpMyAdmin):** Import `smartfactory/database/schema.sql`, then `smartfactory/database/seed.sql`.
4. **Launch the app:**
   ```text
   http://localhost/smartfactory/
   ```

### Demo Login Accounts

| Role | Email | Password | Access Level |
|---|---|---|---|
| **Admin** | `admin@nexaplant.local` | `Admin@123` | Full system access including Team & Roles |
| **Supervisor** | `supervisor@nexaplant.local` | `Super@123` | Equipment, Work Orders, Shift Output, Alerts, Analytics & CSV |
| **Operator** | `operator@nexaplant.local` | `Oper@123` | Operations Hub, View Equipment/Orders, Log Shift Output, Report/Resolve Alerts |

---

## Project Structure

```text
smartfactory/
├── index.php                       # Entry redirect (Operations Hub or Login)
├── setup.php                       # One-click DB + hashed admin initializer (auto-locks)
├── config/
│   └── database.php                # Shared PDO connection & dynamic BASE_URL
├── database/
│   ├── schema.sql                  # 5 InnoDB tables & 6 foreign keys
│   └── seed.sql                    # Sample Aerospace/EV data & bcrypt demo accounts
├── includes/
│   ├── auth.php                    # Sessions, RBAC, idle timeout, security headers
│   ├── functions.php               # Escaping, CSRF, flash messages, order # generator
│   ├── header.php                  # Topbar, breadcrumbs, live clock, theme toggle
│   ├── sidebar.php                 # Role-aware navigation & CSRF logout
│   └── footer.php                  # Shared footer & confirmation modal
├── assets/
│   ├── css/styles.css              # Obsidian Slate & Teal 3D SCADA design system
│   └── js/app.js                   # Theme toggle, 3D tilt, modals, offline SVG charts
├── auth/                           # login.php, logout.php
├── dashboard/                      # index.php (3x2 Bento KPIs & SCADA charts)
├── machines/                       # index.php, create.php, edit.php, delete.php
├── work_orders/                    # index.php, create.php, edit.php, view.php, delete.php
├── production/                     # index.php, create.php (transactional)
├── downtime/                       # index.php, create.php, resolve.php
├── reports/                        # index.php (7 reports + charts), export.php (CSV)
├── users/                          # index.php, create.php, edit.php, delete.php
├── README.md                       # App documentation
├── DEMO_GUIDE.md                   # Live presentation guide
├── SCREEN_RECORDING_SCRIPT.md      # 10-minute recording script & 20 Q&As
└── FINAL_DEMO_CHECKLIST.md         # Step-by-step live demo checklist
```

---

## Automated CI & Verification

- **GitHub Actions CI (`.github/workflows/ci.yml`)**: Automatically spins up **MariaDB 10.6** and **PHP 8.2** on every push/PR to `main`, runs `php -l` across all 31 PHP files, imports `schema.sql` & `seed.sql`, and executes `tests/ci_test.php` (31 end-to-end integration, security, and RBAC assertions).

---

## Documentation Guides

- [DEMO_GUIDE.md](smartfactory/DEMO_GUIDE.md) — Beginner-friendly walkthrough for presentations
- [SCREEN_RECORDING_SCRIPT.md](smartfactory/SCREEN_RECORDING_SCRIPT.md) — Timed 10-minute recording script & 20 faculty Q&As
- [FINAL_DEMO_CHECKLIST.md](smartfactory/FINAL_DEMO_CHECKLIST.md) — 5-minute & 10-minute live demo checklists
