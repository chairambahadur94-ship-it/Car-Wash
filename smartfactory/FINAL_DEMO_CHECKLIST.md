# SmartFactory MES — Final Live Demonstration Checklist

Every step in this checklist has been tested live against **XAMPP Apache (`http://localhost/smartfactory`)** and **MariaDB 10.4.32** using the exact URLs, credentials, and sample values below.

---

## Data Prerequisites & Safety Rules

Before starting your live demonstration, verify:
1. Project folder is deployed at `C:\xampp\htdocs\smartfactory\`.
2. Database `smartfactory_mes` is initialized with the 4 default users, 6 seeded machines (`CNC-001` to `ASM-006`), 6 seeded work orders (`WO-2026-0001` to `WO-2026-0006`), 8 production logs, and 3 downtime logs.
3. **Never delete seeded records during the demo.** This checklist uses a dedicated machine (`CNC-DEMO-900`) and work order (`WO-DEMO-900`) so all seeded factory data stays untouched.
4. Make sure you are **logged out** before Step 2.

---

## Complete 11-Step Live Demonstration Sequence

### Step 1 — Start Apache and MariaDB using XAMPP
- **Exact Page / App:** XAMPP Control Panel (Desktop / Start Menu)
- **Account / Role Required:** None (local machine)
- **Exact Action:** Click **Start** next to **Apache** and **Start** next to **MySQL**. Wait until both modules highlight green with active port numbers (`80, 443` and `3306`).
- **Expected Result:** Both Apache and MySQL show status **Running** with PIDs and ports.
- **What to Say:** *"I am running SmartFactory MES locally using XAMPP—Apache serves our PHP pages and MySQL runs our MariaDB database."*

---

### Step 2 — Open SmartFactory MES
- **Exact Page URL:** `http://localhost/smartfactory/`
- **Account / Role Required:** Guest (logged out)
- **Exact Action:** Type `http://localhost/smartfactory/` in the browser address bar and press Enter.
- **Expected Result:** Automatically redirects (`302`) to `http://localhost/smartfactory/auth/login.php`, displaying the dark navy Sign In screen.
- **What to Say:** *"When an unauthenticated visitor opens the application, `index.php` checks `is_logged_in()` and automatically redirects them to the secure login page."*

---

### Step 3 — Log in as Admin
- **Exact Page URL:** `http://localhost/smartfactory/auth/login.php`
- **Account / Role Required:** **Admin** — `admin@smartfactory.local` / `Admin@123`
- **Exact Action:**
  1. *(Optional)* Enter a wrong password first to show rejection.
  2. Enter `admin@smartfactory.local` and `Admin@123`, then click **Sign In to Dashboard**.
- **Expected Result:** Redirects to `http://localhost/smartfactory/dashboard/index.php` with green flash banner *"Welcome back, Alex Mercer!"* and role badge **Admin**.
- **What to Say:** *"Our login uses `password_verify()` to match the typed password against the bcrypt hash stored in MariaDB, and `session_regenerate_id(true)` creates a fresh session ID for security."*

---

### Step 4 — Show Dashboard Statistics
- **Exact Page URL:** `http://localhost/smartfactory/dashboard/index.php`
- **Account / Role Required:** Admin (already signed in)
- **Exact Action:** Scroll through the 9 KPI cards, the **Production Summary** strip, **Recent Work Orders**, **Machine Status Overview**, and **Recent Production Activities**.
- **Expected Result:** Live SQL values display (6 Total Machines, 4 Active, 1 Under Maintenance, 1 Current Downtime, 6 Work Orders, 1,605 Total Units Produced, 26 Rejected Units, 98.4% Quality Yield).
- **What to Say:** *"Every number on this dashboard is calculated live from MariaDB using SQL `COUNT()` and `SUM()` queries—nothing is hardcoded."*

---

### Step 5 — Create a Machine
- **Exact Page URL:** `http://localhost/smartfactory/machines/create.php` (via **Machines** → **+ Add Machine**)
- **Account / Role Required:** Admin (or Supervisor)
- **Exact Action:** Fill in:
  - Machine Name: `Demo CNC Lathe 900`
  - Machine Code: `CNC-DEMO-900`
  - Machine Type: `CNC Lathe`
  - Initial Status: `Active`
  - Shop-Floor Location: `Bay D - Demo`
  - Click **Save Machine**.
- **Expected Result:** Redirects to `http://localhost/smartfactory/machines/index.php` with green alert *"Machine 'Demo CNC Lathe 900' (CNC-DEMO-900) added successfully."* and the new row visible at the top of the table.
- **What to Say:** *"This form inserts into the `machines` table using a PDO prepared statement with named placeholders, which prevents SQL injection, and validates that the machine code is unique."*

---

### Step 6 — Create a Work Order and Assign a Machine & Operator
- **Exact Page URL:** `http://localhost/smartfactory/work_orders/create.php` (via **Work Orders** → **+ Create Work Order**)
- **Account / Role Required:** Admin (or Supervisor)
- **Exact Action:** Fill in:
  - Order Number: keep auto-generated number (or type `WO-DEMO-900`)
  - Product Name: `Demo Gear Shaft`
  - Target Quantity: `50`
  - Assigned Machine: `Demo CNC Lathe 900 (CNC-DEMO-900 — Active)`
  - Assigned Operator: `Marcus Vance (Operator)`
  - Priority: `High`, Status: `Pending`
  - Start Date: today, Due Date: 5 days from today
  - Click **Create Work Order**.
- **Expected Result:** Redirects to `http://localhost/smartfactory/work_orders/index.php` showing the new work order at `0%` (`0 / 50 units`). Click **View** (`work_orders/view.php?id=...`) to show the detail page.
- **What to Say:** *"The work order links `machine_id` and `assigned_operator` via foreign keys to the `machines` and `users` tables, and automatically generates a unique order number."*

---

### Step 7 — Record Production and Show Updated Quantities
- **Exact Page URL:** `http://localhost/smartfactory/production/create.php` (via **+ Log Production** from the work order or sidebar)
- **Account / Role Required:** Admin, Supervisor, or Operator
- **Exact Action:**
  1. Select your new `Demo Gear Shaft` work order (note the live hint: *"Remaining allowed: 50 units"*).
  2. *(Optional boundary test)* Enter `60` produced and submit → show error *"Produced quantity (60) exceeds remaining work order quantity"*.
  3. Enter Produced Quantity: `30`, Rejected Quantity: `2`, Notes: `Live demo shift batch`, and click **Submit Production Record**.
- **Expected Result:** Redirects to `http://localhost/smartfactory/production/index.php` with green alert *"Logged 30 produced and 2 rejected units..."*. The work order automatically updates to `30 / 50` and status **In Progress**.
- **What to Say:** *"Production logging runs inside a MariaDB transaction (`beginTransaction()` + `SELECT ... FOR UPDATE`). It records the entry in `production_logs` and updates `work_orders.completed_quantity` together so the data stays consistent and can never exceed the target quantity."*

---

### Step 8 — Report Machine Downtime and Resolve It
- **Exact Page URL:**
  - Report: `http://localhost/smartfactory/downtime/create.php`
  - Resolve: `http://localhost/smartfactory/downtime/index.php`
- **Account / Role Required:** Admin, Supervisor, or Operator
- **Exact Action:**
  1. Go to **Downtime Logs** → **+ Report Breakdown**.
  2. Select `Demo CNC Lathe 900 (CNC-DEMO-900)`, Reason: `Demo Coolant Pressure Drop`, leave **End Time** empty, keep *"Automatically set machine status to Maintenance"* checked, click **Log Downtime Event**.
  3. On `downtime/index.php`, point to the new **Active** breakdown, then click **Resolve** and confirm in the modal.
- **Expected Result:** Reporting creates an **Active** incident and switches `CNC-DEMO-900` to **Maintenance**; resolving marks it **Resolved** with an end timestamp and automatically restores `CNC-DEMO-900` to **Active**.
- **What to Say:** *"Reporting an active breakdown automatically puts the machine into Maintenance so supervisors see it immediately. Clicking Resolve records the end time, computes downtime duration, and restores the machine to Active."*

---

### Step 9 — Generate Production Reports and Export CSV
- **Exact Page URL:**
  - Reports: `http://localhost/smartfactory/reports/index.php`
  - Export: `http://localhost/smartfactory/reports/export.php?type=daily...`
- **Account / Role Required:** Admin or Supervisor
- **Exact Action:**
  1. Click **Reports & Export** in the sidebar.
  2. Click across tabs (**Daily Production**, **Machine Performance**, **Downtime History**, **Work Order Completion**).
  3. Click **Export CSV**.
- **Expected Result:** Each tab renders SQL-aggregated totals cleanly; clicking **Export CSV** downloads `smartfactory_<type>_report_<from>_to_<to>.csv`.
- **What to Say:** *"All seven reports use SQL aggregation (`SUM`, `COUNT`, `GROUP BY`) with date filtering, and Export CSV generates a real spreadsheet-safe CSV file directly from MariaDB."*

---

### Step 10 — Demonstrate User Roles and Permissions
- **Exact Page URLs:**
  - Login: `http://localhost/smartfactory/auth/login.php`
  - Restricted test URL: `http://localhost/smartfactory/users/index.php`
- **Account / Role Required:** **Operator** (`operator@smartfactory.local` / `Oper@123`) and **Supervisor** (`supervisor@smartfactory.local` / `Super@123`)
- **Exact Action:**
  1. Click **Sign Out**, then log in as **Operator** (`operator@smartfactory.local` / `Oper@123`).
  2. Show that **Reports** and **User Management** are hidden in the sidebar, and manually open `http://localhost/smartfactory/users/index.php` → blocked with *"Access denied"*.
  3. Click **Sign Out**, then log in as **Supervisor** (`supervisor@smartfactory.local` / `Super@123`).
  4. Show that **Reports & Export** works, while `http://localhost/smartfactory/users/index.php` is still blocked.
- **Expected Result:** Both roles see only their authorized menu items, and direct URL access to unauthorized routes redirects to the dashboard with *"Access denied"*.
- **What to Say:** *"Permissions are enforced on the server side with `require_role()`, not just hidden in the UI—so typing a restricted URL directly still blocks unauthorized roles."*

---

### Step 11 — Log Out and Demonstrate Protected-Page Redirection
- **Exact Page URL:**
  - Logout: `http://localhost/smartfactory/auth/logout.php` (via sidebar **Sign Out** button)
  - Protection check: `http://localhost/smartfactory/dashboard/index.php`
- **Account / Role Required:** Any signed-in user → becomes Guest
- **Exact Action:**
  1. Click **Sign Out** at the bottom of the sidebar.
  2. Type `http://localhost/smartfactory/dashboard/index.php` in the browser address bar and press Enter.
- **Expected Result:** Logout shows *"You have been signed out securely."* and navigating to `dashboard/index.php` immediately redirects back to `auth/login.php` with *"Please sign in to access SmartFactory MES."*
- **What to Say:** *"Logout clears `$_SESSION`, expires the session cookie, and calls `session_destroy()`. Trying to reopen any protected page immediately redirects back to login."*

---

## Recovery Procedures (If Anything Goes Wrong)

| Problem During Demo | Quick Fix |
|---------------------|-----------|
| **"Machine code `CNC-DEMO-900` already exists"** (from a prior rehearsal) | Simply use `CNC-DEMO-901` (and `WO-DEMO-901`), **or** clean up prior demo records before starting. |
| **Need to clean up demo records after rehearsal** | In **phpMyAdmin** (`http://localhost/phpmyadmin` → `smartfactory_mes` → **SQL** tab), run:<br>`DELETE FROM work_orders WHERE order_number LIKE 'WO-DEMO-%';`<br>`DELETE FROM downtime_logs WHERE reason LIKE 'Demo %';`<br>`DELETE FROM machines WHERE machine_code LIKE 'CNC-DEMO-%';` |
| **"403 Forbidden — Invalid or expired security (CSRF) token"** | Click **Return Safely** or refresh the form page (`F5`) to get a fresh session CSRF token, then submit again. |
| **"Database Connection Failed"** | Open XAMPP Control Panel and confirm **MySQL** is green/running on port `3306`. |
| **Want a 100% fresh database reset** | In phpMyAdmin, drop `smartfactory_mes`, then run `C:\xampp\php\php.exe C:\xampp\htdocs\smartfactory\setup.php` (or visit `http://localhost/smartfactory/setup.php`). |

---

## Concise 5-Minute Express Demo Plan

Use this if your instructor gives you only **5 minutes**:

| Time | Steps Covered | What to Show |
|------|---------------|--------------|
| **0:00 – 0:45** | Steps 1–3 | Open `http://localhost/smartfactory/` → show login redirect → log in as **Admin** (`admin@smartfactory.local` / `Admin@123`). |
| **0:45 – 1:30** | Step 4 | Point out live SQL KPI cards on `dashboard/index.php` and mention the 5 tables + 6 foreign keys. |
| **1:30 – 2:30** | Steps 5–6 | Create `CNC-DEMO-900` (`machines/create.php`) → create `WO-DEMO-900` for `50` units (`work_orders/create.php`). |
| **2:30 – 3:30** | Steps 7–8 | Log `30` produced + `2` rejected (`production/create.php`) showing `In Progress` → report & resolve downtime (`downtime/create.php` & `index.php`). |
| **3:30 – 4:15** | Step 9 | Open `reports/index.php` → click **Export CSV**. |
| **4:15 – 5:00** | Steps 10–11 | Sign out → log in as **Operator** → show `/users/index.php` blocked → sign out → show `/dashboard/index.php` redirects to login. |

---

## Complete 10-Minute Full Demo Plan

Use this for a thorough **10-minute presentation or screen recording** (pairs directly with [SCREEN_RECORDING_SCRIPT.md](SCREEN_RECORDING_SCRIPT.md)):

| Time | Steps Covered | Focus Area |
|------|---------------|------------|
| **0:00 – 1:15** | Steps 1–2 + DB | XAMPP services running, phpMyAdmin showing 5 tables & bcrypt password hashes, `database/schema.sql` foreign keys. |
| **1:15 – 2:30** | Steps 3–4 | Invalid password rejection, Admin login (`password_verify()`), live Dashboard KPI walkthrough. |
| **2:30 – 3:45** | Step 5 | Machines search/filter (`SELECT` + `foreach`), create `CNC-DEMO-900` (prepared statement), show FK delete protection on `CNC-001`. |
| **3:45 – 4:45** | Step 6 | Create `WO-DEMO-900` assigned to `CNC-DEMO-900` and Marcus Vance; inspect `work_orders/view.php`. |
| **4:45 – 6:15** | Step 7 | Test over-limit rejection (`60 > 50`), submit valid batch (`30` produced, `2` rejected), explain transaction in `production/create.php`. |
| **6:15 – 7:15** | Step 8 | Report breakdown (`Maintenance` transition), resolve breakdown (`Active` restoration) with duration calculation. |
| **7:15 – 8:15** | Step 9 | Browse multiple report tabs (`daily`, `machines`, `downtime`, `work_orders`) and download CSV export. |
| **8:15 – 9:15** | Step 10 | Switch to **Operator** and **Supervisor** accounts, proving server-side RBAC on `/users/index.php` and `/reports/index.php`. |
| **9:15 – 10:00** | Step 11 + Wrap-up | Click **Sign Out**, prove `/dashboard/index.php` redirects to login, summarize all 7 mandatory requirements. |
