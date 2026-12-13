# NexaPlant MES — Manufacturing Execution System

## 1. Project Introduction

**NexaPlant MES** is a full-stack, industrial-grade Manufacturing Execution System built to manage real shop-floor operations: equipment readiness, work order scheduling, transactional shift production logging, machine breakdown/downtime resolution, SQL-aggregated operational reporting with CSV export, and role-based user administration.

It is engineered specifically for local deployment on **XAMPP** using clean, readable PHP and MariaDB with zero external frameworks or paid cloud dependencies.

---

## 2. Technology Stack

| Layer        | Technology |
|--------------|------------|
| **Frontend** | HTML5, CSS3 (single unified dark navy industrial stylesheet `assets/css/styles.css`), Vanilla JavaScript (`assets/js/app.js`) |
| **Backend**  | PHP 8.2+ using PDO (`PDO::ATTR_EMULATE_PREPARES => false`) |
| **Database** | MariaDB / MySQL (`smartfactory_mes`, InnoDB engine, `utf8mb4_unicode_ci`) |
| **Server**   | XAMPP (Apache HTTP Server + MariaDB) |

---

## 3. Database Architecture

Database name: **`nexaplant_mes`** (defined in `database/schema.sql`)

| Table | Purpose | Foreign Keys |
|-------|---------|--------------|
| `users` | System accounts with bcrypt-hashed passwords and RBAC roles (`Admin`, `Supervisor`, `Operator`) | — |
| `machines` | Shop-floor equipment inventory, unique `machine_code`, status (`Active`, `Idle`, `Maintenance`, `Offline`), and location | — |
| `work_orders` | Manufacturing jobs with unique `order_number`, target/completed quantities, priority, status, and dates | `machine_id → machines(id)` (`ON DELETE RESTRICT`), `assigned_operator → users(id)` (`ON DELETE SET NULL`) |
| `production_logs` | Shift output records capturing `produced_quantity`, `rejected_quantity`, notes, and operator audit trail | `work_order_id → work_orders(id)` (`ON DELETE CASCADE`), `recorded_by → users(id)` (`ON DELETE SET NULL`) |
| `downtime_logs` | Machine breakdown incidents with `start_time`, `end_time`, `status` (`Active` / `Resolved`), and reporter | `machine_id → machines(id)` (`ON DELETE RESTRICT`), `recorded_by → users(id)` (`ON DELETE SET NULL`) |

---

## 4. Installation Steps (XAMPP)

1. **Copy the project folder** into your XAMPP web root:
   ```text
   C:\xampp\htdocs\smartfactory\
   ```
2. **Start XAMPP services**: Open the XAMPP Control Panel and start **Apache** and **MySQL**.
3. **Configure database credentials** (if different from XAMPP defaults) in `config/database.php`:
   ```php
   define('DB_HOST', '127.0.0.1');
   define('DB_PORT', '3306');
   define('DB_NAME', 'nexaplant_mes');
   define('DB_USER', 'root');
   define('DB_PASS', '');
   ```
4. **Initialize the database & default accounts**:
   - **Option A (Recommended)**: Visit `http://localhost/smartfactory/setup.php` in your browser (or run `php setup.php` in CLI). It creates the database, all 5 tables, default hashed accounts, and sample factory data idempotently.
   - **Option B (Manual phpMyAdmin)**: Open `http://localhost/phpmyadmin`, import `database/schema.sql`, then import `database/seed.sql`.
5. **Launch the application**:
   ```text
   http://localhost/smartfactory/
   ```

---

## 5. Login Credentials for Demonstration

| Role           | Email                             | Password    | Access Scope |
|----------------|-----------------------------------|-------------|--------------|
| **Admin**      | `admin@nexaplant.local`           | `Admin@123` | Full access to all modules including User Management |
| **Supervisor** | `supervisor@nexaplant.local`      | `Super@123` | Dashboard, Machines CRUD, Work Orders CRUD, Production, Downtime, Reports & CSV Export |
| **Operator**   | `operator@nexaplant.local`        | `Oper@123`  | Dashboard, View Machines & Work Orders, Log Production, Report & Resolve Downtime |

---

## 6. Module Descriptions

- **Operations Dashboard (`dashboard/index.php`)**: Live SQL-aggregated KPIs (total/active/maintenance machines, active downtime events, work order counts, total produced/rejected units, quality yield %), recent work orders with progress bars, machine status overview, recent production logs, and role-aware quick actions.
- **Machine Management (`machines/`)**: Full CRUD, search by name/code/type/location, status filter, inline quick status switcher, and safe deletion that blocks removing machines referenced by work orders or downtime logs.
- **Work Order Management (`work_orders/`)**: Create/edit/view/delete work orders, auto-generated unique order numbers (`WO-YYYYMMDD-XXXX`), search & filter by status/priority, completion progress bars, and `completed_quantity <= quantity` enforcement.
- **Production Tracking (`production/`)**: Transactional production entry (`beginTransaction()` + `SELECT ... FOR UPDATE`) that validates remaining units, inserts into `production_logs`, updates `work_orders.completed_quantity`, auto-completes finished orders, and prevents duplicate submissions with one-time nonces.
- **Downtime Management (`downtime/`)**: Report machine breakdowns (optionally switching machine status to `Maintenance`), resolve active incidents with automatic timestamping and machine restoration to `Active`, and track cumulative downtime duration.
- **Reports & CSV Export (`reports/`)**: Seven SQL-aggregated reports (Daily, Weekly, Monthly Production, Rejected Products, Machine Performance, Downtime History, Work Order Completion) with date-range filtering and downloadable CSV export.
- **User Management (`users/`)**: Admin-only user directory, creation, role assignment, password reset, and safe deletion (blocks deleting your own account or the last remaining Admin).

---

## 7. Security Features

- **SQL Injection Prevention**: Every query with user input uses PDO prepared statements (`ATTR_EMULATE_PREPARES => false`).
- **XSS Prevention**: All rendered output is escaped via `e()` (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`).
- **CSRF Protection**: Cryptographic per-session CSRF tokens (`random_bytes(32)`) verified via `hash_equals()`; missing or invalid tokens return HTTP `403 Forbidden`.
- **Password Security**: Passwords are hashed with `password_hash($pw, PASSWORD_DEFAULT)` (bcrypt) and verified via `password_verify()`. Plain-text passwords are never stored.
- **Session & Header Security**: `httponly`, `samesite=Lax`, `session.use_strict_mode=1`, `session_regenerate_id(true)` on login, full cookie expiry + `session_destroy()` on logout, plus `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, and `Cache-Control: no-store` on authenticated pages.
- **Server-Side RBAC**: `require_login()` and `require_role()` protect every endpoint including CSV exports and POST actions.
- **CSV Formula Neutralization**: Exported CSV strings starting with `=`, `+`, `-`, or `@` are neutralized against spreadsheet formula injection.

---

## 8. Testing Results

Verified locally against **PHP 8.2.12** and **MariaDB 10.4.32 (XAMPP)**:

- **PHP Syntax Check (`php -l`)**: **31 / 31 files passed**, 0 syntax errors.
- **End-to-End Integration & Security Test Suite**: **61 / 61 tests passed, 0 failed**, covering:
  - PDO connection, 6 foreign-key constraints, and bcrypt password verification
  - Unauthenticated redirects on all 7 protected modules + logout session destruction
  - Security headers (`nosniff`, `SAMEORIGIN`, `no-store`) and HTTP `403` CSRF rejection
  - Admin, Supervisor, and Operator RBAC enforcement (including CSV export permissions)
  - Machine CRUD, FK-protected deletion, and invalid input/ID rejection
  - Work order CRUD, date/quantity validation, and detail view
  - Transactional production logging, exact completion boundary, completed-order blocking, over-limit rejection, and duplicate-nonce rejection
  - Downtime reporting (`Maintenance` transition) and resolution (`Active` restoration)
  - All 7 SQL-aggregated reports and `text/csv` export
  - Live dashboard totals matching MariaDB aggregates with 0 orphaned foreign keys

---

## 9. Screenshots Checklist

When capturing screenshots for submission or portfolio documentation, include:

- [ ] **Login Page** (`auth/login.php`) — Dark navy authentication screen with validation alert
- [ ] **Operations Dashboard** (`dashboard/index.php`) — Live KPI cards, production summary, and recent tables
- [ ] **Machine Management** (`machines/index.php`) — Search/filter bar, inline status dropdowns, and delete confirmation modal
- [ ] **Work Orders List & Detail View** (`work_orders/index.php` and `work_orders/view.php`) — Progress bars and production log history
- [ ] **Production Entry Form** (`production/create.php`) — Dynamic remaining-quantity helper and transactional submission
- [ ] **Downtime Management** (`downtime/index.php`) — Active breakdown banner and Resolve action
- [ ] **Reports & CSV Export** (`reports/index.php`) — Report tabs, date filter, and exported CSV preview
- [ ] **User Management** (`users/index.php`) — Role badges and Admin-only controls
- [ ] **Mobile Responsive View** — Collapsible sidebar drawer on narrow viewport (`<= 860px`)

---

## 10. Demonstration Guide

See [DEMO_GUIDE.md](DEMO_GUIDE.md) for a step-by-step live walkthrough and beginner-friendly code explanations for student presentations.
