# SmartFactory MES — Student Demonstration Guide

Use this step-by-step walkthrough during your live project presentation or grading viva. Every technical explanation is kept clear and beginner-friendly.

---

## 1. Starting the Project (Before Presenting)

1. Make sure the `smartfactory` folder is inside `C:\xampp\htdocs\smartfactory\`.
2. Open the **XAMPP Control Panel** and click **Start** next to:
   - **Apache** (runs PHP and serves web pages)
   - **MySQL** (runs the MariaDB database)
3. Verify the database is ready by visiting:
   `http://localhost/smartfactory/setup.php`
4. Open the login page:
   `http://localhost/smartfactory/`

---

## 2. Demonstrating Authentication & User Roles

Start by proving that **protected pages cannot be opened without logging in**:
1. In the browser address bar, type `http://localhost/smartfactory/dashboard/index.php`.
2. Show that the app immediately redirects you back to `auth/login.php` with a warning message.
3. Try entering a **wrong password** (e.g., `admin@smartfactory.local` / `wrong123`) to show that login is rejected.

Now demonstrate the **three roles**:

| Role | Email | Password | What to Point Out |
|------|-------|----------|-------------------|
| **Admin** | `admin@smartfactory.local` | `Admin@123` | Sees **all** sidebar links, including **User Management** and **Reports**. |
| **Supervisor** | `supervisor@smartfactory.local` | `Super@123` | Can manage Machines, Work Orders, Production, Downtime, and Reports — **cannot** see or open User Management. |
| **Operator** | `operator@smartfactory.local` | `Oper@123` | Can view Dashboard/Machines/Orders, **Log Production**, and **Report/Resolve Downtime** — **cannot** add/delete machines, create work orders, view reports, or manage users. |

> **Tip**: Log in as **Operator** briefly and try typing `/users/index.php` or `/reports/index.php` directly in the URL bar — the server blocks it and redirects to the dashboard with *"Access denied"*. This proves authorization is enforced on the **server**, not just by hiding sidebar buttons.

---

## 3. Demonstrating Machine Management (Log in as Admin or Supervisor)

1. Click **Machines** in the sidebar (`machines/index.php`).
2. Use the **Search** box (tip: press `/` on your keyboard to jump straight to search) and **Status** filter.
3. Click **+ Add Machine** (`machines/create.php`):
   - Machine Name: `CNC Lathe L-200`
   - Machine Code: `CNC-200`
   - Machine Type: `CNC Lathe`
   - Status: `Active`
   - Location: `Bay D - Line 1`
   - Click **Save Machine** — notice the loading spinner and green success alert.
4. Change a machine's status directly using the inline dropdown in the table.
5. Click **Delete** on a machine that already has work orders (like `CNC-001`):
   - A confirmation modal pops up.
   - Confirming shows a red error banner: *"Cannot delete... it is referenced by work order(s)."* This proves foreign-key integrity!
6. Delete your newly created `CNC-200` machine to show safe deletion works when no work orders depend on it.

---

## 4. Demonstrating Work Order Management

1. Click **Work Orders** → **+ Create Work Order** (`work_orders/create.php`).
2. Point out that the **Order Number** (`WO-YYYYMMDD-XXXX`) is generated automatically.
3. Enter:
   - Product Name: `Steel Gear Assembly`
   - Target Quantity: `50`
   - Assigned Machine: `CNC Milling Center Alpha (CNC-001)`
   - Assigned Operator: `Marcus Vance (Operator)`
   - Priority: `High`, Status: `Pending`
   - Click **Create Work Order**.
4. Click **View** on the new work order (`work_orders/view.php`) to show its progress bar (`0%`) and empty production log history.

---

## 5. Demonstrating Transactional Production Tracking

1. From the work order detail page (or **Production Tracking** → **+ Log Production Entry**), select your new `Steel Gear Assembly` work order.
2. Point out the live helper under the dropdown: *"Completed: 0 / 50 units — Remaining allowed: 50 units."*
3. **Test quantity limit protection**: Try entering `60` produced units and submit → rejected because `60 > 50`.
4. **Log a valid batch**: Enter `30` produced, `2` rejected, notes: `"First shift batch passed QA"`, and submit.
   - Show that the work order automatically changes from **Pending** to **In Progress** (`30 / 50`, `60%`).
5. **Complete the order**: Log the remaining `20` produced units.
   - Show that the work order automatically changes to **Completed** (`50 / 50`, `100%`), and can no longer accept extra production.
6. Return to the **Dashboard** to show the live KPI counters updated immediately from MariaDB!

---

## 6. Demonstrating Downtime Management

1. Click **Downtime Logs** → **+ Report Breakdown** (`downtime/create.php`).
2. Select `CNC Milling Center Alpha (CNC-001)`, Reason: `Coolant Pump Pressure Drop`, leave **End Time** empty, keep *"Automatically set machine status to Maintenance"* checked, and click **Log Downtime Event**.
3. Show that:
   - The breakdown appears as **Active** at the top of the table.
   - On the **Machines** page (and Dashboard), `CNC-001` is now **Maintenance** and Active Downtime increased by 1.
4. Click **Resolve** on the active breakdown and confirm in the modal.
   - The incident changes to **Resolved** with an automatic end time and calculated duration.
   - `CNC-001` is automatically restored to **Active**!

---

## 7. Demonstrating Reports & CSV Export

1. Click **Reports & Export** (`reports/index.php`).
2. Switch across the tabs: **Daily Production**, **Weekly Production**, **Monthly Production**, **Rejected Products**, **Machine Performance**, **Downtime History**, and **Work Order Completion**.
3. Adjust the **From Date / To Date** filter and click **Apply Range**.
4. Click **Export CSV** (`reports/export.php`) — a `.csv` file downloads immediately and can be opened in Excel.

---

## 8. Demonstrating Logout

1. Click **Sign Out** at the bottom of the sidebar (`auth/logout.php`).
2. Press the browser **Back** button or type `http://localhost/smartfactory/dashboard/index.php`.
3. Show that you are redirected to the login screen because the session was destroyed and caching is disabled (`Cache-Control: no-store`).

---

## 9. How to Explain Key Technical Concepts to Your Instructor

### A. Database Relationships (5 Tables & Foreign Keys)
> *"Our database `smartfactory_mes` has 5 related InnoDB tables:*
> 1. `users` stores staff accounts and roles.
> 2. `machines` stores factory equipment.
> 3. `work_orders` connects a job to a `machine_id` (foreign key to `machines.id`) and an `assigned_operator` (foreign key to `users.id`).
> 4. `production_logs` links each shift output entry to a `work_order_id` (`work_orders.id`) and `recorded_by` (`users.id`).
> 5. `downtime_logs` links each breakdown to a `machine_id` (`machines.id`) and `recorded_by` (`users.id`).
>
> *We use `ON DELETE RESTRICT` on machines so you cannot accidentally delete a machine that still has work orders or downtime history, and `ON DELETE SET NULL` on users so deleting a former employee never erases production audit logs."*

### B. Password Hashing (`password_hash()` & `password_verify()`)
> *"We never store plain-text passwords in MariaDB. When a user is created in `setup.php` or `users/create.php`, PHP's `password_hash($password, PASSWORD_DEFAULT)` generates a salted bcrypt hash (starting with `$2y$10$...`). Even if someone reads the `users` table in phpMyAdmin, they cannot see the real passwords. During login in `auth/login.php`, `password_verify($typedPassword, $hashFromDb)` securely checks if the typed password matches the stored hash, and then `session_regenerate_id(true)` creates a fresh session ID to prevent session fixation."*

### C. PDO Prepared Statements (SQL Injection Prevention)
> *"Every database query that uses user input — like login, search filters, or form inserts — uses PDO prepared statements (`$pdo->prepare(...)` with named placeholders like `:email` or `:machine_code` and `$stmt->execute([...])`). Because SQL structure and user data are sent separately to MariaDB (`PDO::ATTR_EMULATE_PREPARES => false`), an attacker typing `' OR 1=1 --` into a form is treated as harmless plain text instead of executable SQL."*

### D. Database Transactions in Production Tracking
> *"When an operator logs production in `production/create.php`, two things must happen together: inserting a row into `production_logs` AND adding that quantity to `work_orders.completed_quantity`. We wrap both steps inside `$pdo->beginTransaction()` and lock the work order row with `SELECT ... FOR UPDATE`. If anything fails or exceeds the target quantity, `$pdo->rollBack()` cancels the whole operation so the database never gets out of sync."*
