# SmartFactory MES — Screen Recording Script & Viva Preparation

**Target Recording Length:** 10–11 minutes (within the 8–12 minute window)  
**Audience:** Faculty evaluators / course instructor  
**Tone:** Simple, clear, confident first-year college English

---

## Before You Hit Record (1-Minute Prep)

1. Open **XAMPP Control Panel** and start **Apache** and **MySQL**.
2. Open your browser to `http://localhost/smartfactory/` (make sure you are **logged out** so you start on the Login page).
3. Open a second browser tab to **phpMyAdmin** (`http://localhost/phpmyadmin`) with the `smartfactory_mes` database selected.
4. Open **VS Code** with these files ready in tabs so you can show code quickly when explaining the 7 requirements:
   - `database/schema.sql`
   - `config/database.php`
   - `includes/auth.php`
   - `includes/header.php` & `includes/footer.php`
   - `auth/login.php` & `auth/logout.php`
   - `machines/index.php` & `machines/create.php`
   - `production/create.php`

---

## Part 1: The 7 Mandatory Faculty Requirements (Code-Verified Breakdown)

### Requirement 1: Database with at least 4 tables, including `users` and foreign keys
- **What it does:** Stores all factory data cleanly across **5 related tables** inside the `smartfactory_mes` MariaDB database, keeping records linked and consistent.
- **Actual file:** `database/schema.sql` (and `config/database.php` for the PDO connection).
- **Important SQL & functions:**
  - `CREATE DATABASE IF NOT EXISTS smartfactory_mes`
  - 5 tables: `users`, `machines`, `work_orders`, `production_logs`, `downtime_logs`
  - 6 foreign-key constraints:
    - `fk_work_orders_machine`: `work_orders.machine_id → machines.id` (`ON DELETE RESTRICT`)
    - `fk_work_orders_operator`: `work_orders.assigned_operator → users.id` (`ON DELETE SET NULL`)
    - `fk_production_logs_work_order`: `production_logs.work_order_id → work_orders.id` (`ON DELETE CASCADE`)
    - `fk_production_logs_user`: `production_logs.recorded_by → users.id` (`ON DELETE SET NULL`)
    - `fk_downtime_logs_machine`: `downtime_logs.machine_id → machines.id` (`ON DELETE RESTRICT`)
    - `fk_downtime_logs_user`: `downtime_logs.recorded_by → users.id` (`ON DELETE SET NULL`)
  - PDO connection in `config/database.php` via `get_db()`.
- **Beginner-friendly explanation:** "Instead of putting everything into one giant table, we split the data into 5 tables—users, machines, work orders, production logs, and downtime logs—and connected them with foreign keys. For example, every work order must point to a real machine ID in the `machines` table."
- **What to show on screen:** Show the 5 tables in **phpMyAdmin** (and click **Designer** or open `database/schema.sql` in VS Code to point at `FOREIGN KEY ... REFERENCES`).

---

### Requirement 2: Database list page using `SELECT` and `foreach`
- **What it does:** Reads live records from MariaDB and prints each row inside an HTML table.
- **Actual files:** `machines/index.php` (lines 34–62 for the query, line 133 for `foreach ($machines as $m)`), plus `work_orders/index.php`, `production/index.php`, `downtime/index.php`, `users/index.php`, and `dashboard/index.php`.
- **Important SQL & functions:**
  - `SELECT m.*, (SELECT COUNT(*) FROM work_orders wo WHERE wo.machine_id = m.id) AS work_order_count ... FROM machines m`
  - `$stmt = $pdo->prepare($sql); $stmt->execute($params); $machines = $stmt->fetchAll();`
  - `<?php foreach ($machines as $m): ?>` with `e()` (`htmlspecialchars()`) to safely print each column.
- **Beginner-friendly explanation:** "On the Machines page, PHP runs a `SELECT` query using PDO, stores all rows in the `$machines` array with `fetchAll()`, and then uses a PHP `foreach` loop to print one table row for every machine in the database."
- **What to show on screen:** Show the live **Machines** table in the browser, then briefly switch to `machines/index.php` in VS Code to highlight `SELECT`, `fetchAll()`, and `foreach ($machines as $m)`.

---

### Requirement 3: Database insertion form using prepared statements
- **What it does:** Lets authorized users submit an HTML form to insert a new record into MariaDB safely without SQL injection.
- **Actual files:** `machines/create.php` (lines 48–58), plus `work_orders/create.php`, `production/create.php`, `downtime/create.php`, and `users/create.php`.
- **Important SQL & functions:**
  - `$stmt = $pdo->prepare('INSERT INTO machines (machine_name, machine_code, machine_type, status, location) VALUES (:name, :code, :type, :status, :location)');`
  - `$stmt->execute([':name' => $machineName, ':code' => $machineCode, ...]);`
  - Also calls `require_csrf()` and validates every field before inserting.
- **Beginner-friendly explanation:** "When I submit the Add Machine form, PHP does not paste my typed text directly into the SQL string. Instead, it uses `$pdo->prepare()` with named placeholders like `:name` and `:code`, and passes the data separately in `$stmt->execute()`. This stops SQL injection."
- **What to show on screen:** Fill out and submit the **Add Machine** form in the browser, show the new machine appear in the list, then briefly show `machines/create.php` lines 48–58 in VS Code.

---

### Requirement 4: Login using `password_hash()` and `password_verify()`
- **What it does:** Stores user passwords as encrypted bcrypt hashes and verifies them securely at login.
- **Actual files:**
  - Hashing: `setup.php` (line 80) and `users/create.php` (line 53) and `users/edit.php` (line 86)
  - Verification: `auth/login.php` (lines 27–34)
- **Important SQL & functions:**
  - Creating password: `password_hash($password, PASSWORD_DEFAULT)`
  - Fetching user: `SELECT id, name, email, password, role FROM users WHERE email = :email LIMIT 1`
  - Verifying password: `password_verify($password, $user['password'])`
  - Starting session safely: `login_user($user)` in `includes/auth.php` (calls `session_regenerate_id(true)`).
- **Beginner-friendly explanation:** "We never save plain-text passwords. When a user is created, `password_hash()` scrambles the password into a bcrypt hash starting with `$2y$10$`. When someone logs in, `password_verify()` compares what they typed with the hash in MariaDB."
- **What to show on screen:** Show the `users` table in **phpMyAdmin** (point to the hashed `password` column), then test a wrong password and a correct password on `auth/login.php`, and highlight `password_verify()` in `auth/login.php` line 31.

---

### Requirement 5: Protected pages with authentication checks
- **What it does:** Blocks visitors who are not logged in from opening any dashboard or module page, and also enforces Admin/Supervisor/Operator role rules.
- **Actual files:** `includes/auth.php` (`require_login()` on lines 88–95 and `require_role()` on lines 117–124), called at the top of every protected page (`dashboard/index.php`, `machines/index.php`, `work_orders/index.php`, `production/index.php`, `downtime/index.php`, `reports/index.php`, `users/index.php`).
- **Important functions:**
  - `is_logged_in()` checks `!empty($_SESSION['user']['id'])`
  - `require_login()` sends `Cache-Control: no-store` and redirects guests to `auth/login.php`
  - `require_role(['Admin'])` or `require_role(['Admin', 'Supervisor'])` blocks unauthorized roles on the server side.
- **Beginner-friendly explanation:** "At the very top of every internal page, we call `require_login()`. If `$_SESSION['user']['id']` is missing, PHP immediately redirects the visitor back to `auth/login.php` before any page content loads."
- **What to show on screen:** While logged out, type `http://localhost/smartfactory/dashboard/index.php` in the browser address bar and show the instant redirect to login. Also show `require_login()` in `includes/auth.php`.

---

### Requirement 6: Shared header and footer using PHP `include` and one `styles.css` file
- **What it does:** Reuses the exact same HTML `<head>`, sidebar navigation, top bar, footer, confirmation modal, and stylesheet across every page without copy-pasting code.
- **Actual files:**
  - `includes/header.php` (loads `assets/css/styles.css` on line 17 and includes `includes/sidebar.php` on line 21)
  - `includes/footer.php` (renders footer, confirmation modal, and loads `assets/js/app.js` on line 32)
  - `assets/css/styles.css` (single CSS file styling the entire application)
- **Important PHP syntax:**
  - `include __DIR__ . '/../includes/header.php';`
  - `include __DIR__ . '/../includes/footer.php';`
- **Beginner-friendly explanation:** "Instead of copying the navigation bar and CSS link into 20 different pages, every page simply includes `header.php` at the top and `footer.php` at the bottom, and everything is styled by one `assets/css/styles.css` file."
- **What to show on screen:** Click between 2–3 pages to show the consistent dark navy layout, then show `include __DIR__ . '/../includes/header.php'` and `includes/header.php` line 17 (`styles.css`) in VS Code.

---

### Requirement 7: Working logout that destroys the session
- **What it does:** Completely signs the user out by clearing `$_SESSION`, expiring the browser session cookie, and calling `session_destroy()`.
- **Actual files:** `auth/logout.php` (lines 8–31) and the Sign Out button in `includes/sidebar.php` (lines 108–118).
- **Important PHP functions:**
  - `$_SESSION = [];`
  - `setcookie(session_name(), '', time() - 42000, ...);`
  - `session_destroy();`
  - `redirect('auth/login.php');`
- **Beginner-friendly explanation:** "When I click Sign Out, `auth/logout.php` empties the `$_SESSION` array, deletes the session cookie in the browser, destroys the session on the server with `session_destroy()`, and sends me back to the login page. After that, pressing Back or typing the dashboard URL will not let me back in."
- **What to show on screen:** Click **Sign Out** in the sidebar, show the login page with *"You have been signed out securely."*, then type `http://localhost/smartfactory/dashboard/index.php` to prove access is blocked.

---

## Part 2: Complete Timed Screen Recording Script (10–11 Minutes)

### [0:00 – 0:45] Introduction
- **[ON SCREEN]** Start on `http://localhost/smartfactory/auth/login.php` with XAMPP Control Panel briefly visible showing Apache & MySQL running.
- **[SAY]**
  > "Hello everyone. Today I am demonstrating my project, **SmartFactory MES**—a Manufacturing Execution System built with pure HTML5, CSS3, PHP with PDO, MariaDB, and Vanilla JavaScript running locally on XAMPP.
  >
  > A real factory needs to track its machines, schedule work orders, record shift production, log machine breakdowns, and generate reports. SmartFactory MES handles all of this with live database data and role-based security."

---

### [0:45 – 2:00] Database & Relationships Explanation (Requirement 1)
- **[ON SCREEN]** Switch to **phpMyAdmin** (`smartfactory_mes`), show the 5 tables, click `users` to show hashed passwords, then briefly show `database/schema.sql` in VS Code.
- **[SAY]**
  > "First, let's look at the database—Requirement 1. In phpMyAdmin, our database is called `smartfactory_mes`, and it has **5 InnoDB tables**: `users`, `machines`, `work_orders`, `production_logs`, and `downtime_logs`.
  >
  > In `database/schema.sql`, these tables are connected by **6 foreign keys**:
  > - `work_orders` links to `machines` via `machine_id` and to `users` via `assigned_operator`.
  > - `production_logs` links to `work_orders` via `work_order_id` and to `users` via `recorded_by`.
  > - `downtime_logs` links to `machines` via `machine_id` and to `users` via `recorded_by`.
  >
  > Also notice in the `users` table that every password starts with `$2y$10$`—they are encrypted with bcrypt, never stored as plain text."

---

### [2:00 – 3:15] Protected Pages & Login Demonstration (Requirements 4 & 5)
- **[ON SCREEN]** Switch back to browser. Type `http://localhost/smartfactory/dashboard/index.php` in the URL bar → redirected to `auth/login.php`. Enter wrong password → error shown. Then log in as **Admin** (`admin@smartfactory.local` / `Admin@123`). Briefly show `includes/auth.php` and `auth/login.php` in VS Code.
- **[SAY]**
  > "Now let's test Requirement 5—protected pages. I am currently logged out, so if I try to open `dashboard/index.php` directly, `require_login()` in `includes/auth.php` checks `$_SESSION['user']['id']` and immediately redirects me to the login page.
  >
  > Now for Requirement 4—secure login. If I enter a wrong password, `password_verify()` in `auth/login.php` returns false and rejects it. When I enter the correct Admin credentials—`admin@smartfactory.local` and `Admin@123`—`password_verify()` matches the bcrypt hash, `login_user()` regenerates the session ID with `session_regenerate_id(true)`, and I land on the live dashboard.
  >
  > Every number on this dashboard—6 machines, 4 active, 1 under maintenance, 6 work orders, 1,605 units produced, and 26 rejected—comes directly from live SQL queries in `dashboard/index.php`, not hardcoded numbers."

---

### [3:15 – 4:15] Shared Layout & Role Demonstrations (Requirement 6 + RBAC)
- **[ON SCREEN]** Point to the sidebar (all 7 links visible for Admin). Briefly show `includes/header.php` (loading `assets/css/styles.css` and `includes/sidebar.php`) and `includes/footer.php` in VS Code. Then sign out, log in as **Operator** (`operator@smartfactory.local` / `Oper@123`), show fewer sidebar links, and try opening `/users/index.php` directly → redirected with *"Access denied"*. Then log in as **Supervisor** (`supervisor@smartfactory.local` / `Super@123`), show Reports is visible but User Management is hidden. Then log back in as **Admin** for the main feature walkthrough.
- **[SAY]**
  > "For Requirement 6, notice how every page shares the exact same dark navy sidebar, top bar, and footer. That is done using PHP `include` for `includes/header.php` and `includes/footer.php`, styled by a single stylesheet `assets/css/styles.css`.
  >
  > Let's quickly check our three user roles:
  > - As **Admin**, I have full access, including **User Management**.
  > - Now I'll sign in as **Operator** (`operator@smartfactory.local`). Notice **Reports** and **User Management** are gone. Even if I type `/users/index.php` directly in the URL bar, `require_role(['Admin'])` blocks it on the server and shows *Access denied*.
  > - As **Supervisor** (`supervisor@smartfactory.local`), I can manage machines, work orders, production, downtime, and **Reports**, but I still cannot access **User Management**.
  >
  > Let's sign back in as **Admin** to demonstrate the full production workflow."

---

### [4:15 – 5:45] Machine List & Machine Creation (Requirements 2 & 3)
- **[ON SCREEN]** Click **Machines** (`machines/index.php`). Use the search box and status filter. Click **+ Add Machine** (`machines/create.php`), fill in `CNC Lathe Demo`, `CNC-DEMO1`, `CNC Lathe`, `Active`, `Bay D - Line 1`, submit. Briefly show `machines/index.php` (`SELECT` + `foreach`) and `machines/create.php` (`prepare()` + `execute()`). Try clicking **Delete** on `CNC-001` (referenced by work orders) → blocked safely. Then delete `CNC-DEMO1` → succeeds.
- **[SAY]**
  > "Here is the **Machines** page, which demonstrates Requirement 2. PHP runs a `SELECT` query with PDO, fetches all rows using `fetchAll()`, and loops through them with `foreach ($machines as $m)` to display each row. I can also search or filter by status.
  >
  > Now let's demonstrate Requirement 3—inserting data with prepared statements. I click **Add Machine**, enter `CNC Lathe Demo` with code `CNC-DEMO1`, and click **Save Machine**. In `machines/create.php`, this uses `$pdo->prepare('INSERT INTO machines ... VALUES (:name, :code, ...)')` and `$stmt->execute()`, protecting against SQL injection.
  >
  > Also notice safe deletion: if I try to delete `CNC-001`, a confirmation modal opens, and `machines/delete.php` blocks it because work orders still depend on it. But if I delete `CNC-DEMO1`, which has no work orders, it deletes cleanly."

---

### [5:45 – 6:45] Work Order Creation Demonstration
- **[ON SCREEN]** Click **Work Orders** → **+ Create Work Order** (`work_orders/create.php`). Show the auto-generated order number, enter Product Name `Steel Gear Assembly`, Quantity `50`, select `CNC Milling Center Alpha`, Operator `Marcus Vance`, Priority `High`, Status `Pending`, submit. Click **View** (`work_orders/view.php`) on the new order.
- **[SAY]**
  > "Next, let's create a **Work Order**. Notice the unique order number is auto-generated by `generate_work_order_number()`. I'll enter `Steel Gear Assembly` with a target quantity of `50`, assign it to `CNC-001` and operator `Marcus Vance`, and click **Create Work Order**.
  >
  > Clicking **View** opens `work_orders/view.php`, showing all details, a `0%` progress bar, and the production log history for this job."

---

### [6:45 – 8:00] Production Entry Demonstration (Transactions & Limits)
- **[ON SCREEN]** Click **+ Log Production** (`production/create.php`). Point at the dynamic remaining units hint (`50 remaining`). First enter `60` produced → rejected. Then enter `30` produced, `2` rejected, notes `"Shift A batch"`, submit → order updates to `In Progress (30/50)`. Briefly show `production/create.php` (`beginTransaction()`, `FOR UPDATE`, `commit()`) in VS Code.
- **[SAY]**
  > "Now let's record production output. The form automatically shows that `50` units remain. If I try to enter `60` produced units, the server rejects it because completed quantity can never exceed the ordered quantity.
  >
  > Now I enter `30` produced and `2` rejected with a note and submit. Inside `production/create.php`, this runs inside a **database transaction** (`beginTransaction()` and `SELECT ... FOR UPDATE`). It inserts the row into `production_logs` AND updates `work_orders.completed_quantity` to `30` and status to `In Progress` in one atomic step. If we log the remaining `20` units later, the work order automatically becomes `Completed` and stops accepting extra production."

---

### [8:00 – 9:00] Downtime Reporting & Resolution Demonstration
- **[ON SCREEN]** Click **Downtime Logs** → **+ Report Breakdown** (`downtime/create.php`). Select `CNC Milling Center Alpha`, reason `Coolant Pressure Drop`, leave End Time blank, keep *"Automatically set machine status to Maintenance"* checked, submit. Show it appears as **Active**, then click **Resolve** (`downtime/resolve.php`) and confirm in the modal.
- **[SAY]**
  > "Now let's test **Downtime Management**. I click **Report Breakdown**, select `CNC-001`, enter `Coolant Pressure Drop`, and leave End Time blank since the issue is active. Because the checkbox is checked, `downtime/create.php` logs the Active breakdown and automatically sets the machine status to `Maintenance` inside a transaction.
  >
  > Once repaired, I click **Resolve** and confirm. `downtime/resolve.php` sets the end time, marks the event `Resolved`, calculates the duration, and automatically restores the machine back to `Active`."

---

### [9:00 – 9:45] Reports & CSV Export Demonstration
- **[ON SCREEN]** Click **Reports & Export** (`reports/index.php`). Click through 3–4 tabs (Daily Production, Machine Performance, Downtime History, Work Order Completion). Click **Export CSV** (`reports/export.php`) to show the `.csv` file downloading.
- **[SAY]**
  > "In **Reports & Export**, all seven reports—Daily, Weekly, Monthly Production, Rejected Products, Machine Performance, Downtime History, and Work Order Completion—are calculated live using SQL `SUM()`, `COUNT()`, `GROUP BY`, and date filters. Clicking **Export CSV** calls `reports/export.php`, which streams a downloadable CSV file that opens directly in Excel."

---

### [9:45 – 10:30] Logout Demonstration (Requirement 7)
- **[ON SCREEN]** Click **Sign Out** at the bottom of the sidebar (`auth/logout.php`). Show the login screen with *"You have been signed out securely."* Type `http://localhost/smartfactory/dashboard/index.php` in the URL bar → redirected back to login. Briefly show `auth/logout.php` in VS Code.
- **[SAY]**
  > "Finally, Requirement 7—working logout. When I click **Sign Out**, `auth/logout.php` clears `$_SESSION`, expires the session cookie, calls `session_destroy()`, and redirects to login. If I try to go back to `dashboard/index.php`, the app blocks me and sends me straight back to login."

---

### [10:30 – 11:00] Final Conclusion
- **[ON SCREEN]** Stay on the clean Login screen (or Dashboard overview).
- **[SAY]**
  > "To summarize, SmartFactory MES is a complete, secure, database-driven PHP and MariaDB application that fulfills all seven mandatory requirements—relational foreign keys, `SELECT` with `foreach`, prepared statement inserts, bcrypt authentication, protected pages, shared layout includes with one CSS file, and full session-destroying logout—along with real factory modules for machines, work orders, transactional production tracking, downtime, reports, and role-based user management. Thank you for watching!"

---

## Part 3: 20 Likely Faculty Questions & Exact Project Answers

1. **Q: How does your PHP application connect to MariaDB?**  
   **A:** Through `get_db()` in `config/database.php`, which creates a shared **PDO** connection using DSN `mysql:host=127.0.0.1;port=3306;dbname=smartfactory_mes;charset=utf8mb4` with `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION` and `PDO::ATTR_EMULATE_PREPARES => false`.

2. **Q: Why did you use PDO prepared statements instead of `mysqli_query()` with string concatenation?**  
   **A:** Prepared statements (`$pdo->prepare()` + `$stmt->execute()`) send the SQL structure and user data separately to MariaDB. Even if someone enters malicious SQL like `' OR 1=1 --`, MariaDB treats it as plain text, preventing SQL injection.

3. **Q: What are the 5 tables in your database and how are they related?**  
   **A:** `users`, `machines`, `work_orders`, `production_logs`, and `downtime_logs`. `work_orders` references `machines(id)` and `users(id)`; `production_logs` references `work_orders(id)` and `users(id)`; `downtime_logs` references `machines(id)` and `users(id)`.

4. **Q: Why did you use `ON DELETE RESTRICT` on `machines` but `ON DELETE SET NULL` on `users`?**  
   **A:** `ON DELETE RESTRICT` prevents deleting a machine that still has work orders or downtime history. `ON DELETE SET NULL` lets an Admin delete a former employee's account without deleting historical production or downtime audit logs.

5. **Q: How are user passwords stored and verified?**  
   **A:** When creating or resetting a password (`setup.php`, `users/create.php`, `users/edit.php`), we hash it with `password_hash($password, PASSWORD_DEFAULT)` (bcrypt). On login (`auth/login.php`), we verify it using `password_verify($password, $user['password'])`.

6. **Q: What does `session_regenerate_id(true)` in `login_user()` do?**  
   **A:** It generates a brand-new PHP session ID immediately after a successful login and deletes the old session file. This prevents session fixation attacks.

7. **Q: How do you protect pages from unauthorized users?**  
   **A:** Every protected page includes `includes/auth.php` and calls `require_login()` (which checks `!empty($_SESSION['user']['id'])` and redirects to `auth/login.php`). Role-restricted pages also call `require_role(['Admin'])` or `require_role(['Admin', 'Supervisor'])`.

8. **Q: What happens if an Operator manually types `/users/index.php` or `/reports/export.php` in the browser URL?**  
   **A:** Both pages call `require_role(...)` at the very top on the server side (`Admin` for users, `Admin`/`Supervisor` for reports and CSV export). The server rejects the Operator and redirects them to the dashboard with an *"Access denied"* flash message.

9. **Q: How do you prevent Cross-Site Scripting (XSS)?**  
   **A:** Every dynamic value printed into HTML is wrapped in our helper function `e()` from `includes/functions.php`, which calls `htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`.

10. **Q: What is CSRF and how does your project stop it?**  
    **A:** Cross-Site Request Forgery tricks a logged-in user's browser into submitting an unwanted form. We generate a random 64-character token in `$_SESSION['csrf_token']`, embed it in every POST form using `csrf_field()`, and verify it with `hash_equals()` inside `require_csrf()`. Missing or invalid tokens return HTTP `403 Forbidden`.

11. **Q: Why do you use a database transaction in `production/create.php`?**  
    **A:** Recording production updates two tables: inserting into `production_logs` and updating `work_orders.completed_quantity` and `status`. Wrapping both in `$pdo->beginTransaction()`, locking the row with `SELECT ... FOR UPDATE`, and calling `$pdo->commit()` (or `rollBack()` on error) guarantees the two tables never go out of sync.

12. **Q: How do you stop a user from logging more units than a work order requires?**  
    **A:** Inside the transaction in `production/create.php`, we calculate `$remaining = $wo['quantity'] - $wo['completed_quantity']` and throw an exception if `$producedQty > $remaining` or if `$wo['status'] === 'Completed'`.

13. **Q: How do you prevent duplicate production entries if someone double-clicks Submit?**  
    **A:** Two layers: JavaScript (`assets/js/app.js`) disables the button and shows a loading spinner on submit, and PHP (`production/create.php`) checks a one-time `$_SESSION['prod_submission_nonce']` token that is deleted immediately after commit.

14. **Q: What happens to a machine's status when downtime is reported and then resolved?**  
    **A:** In `downtime/create.php`, logging an Active breakdown (with the checkbox enabled) sets the machine's status to `Maintenance`. When resolved in `downtime/resolve.php`, it checks if the machine has any other Active breakdowns; if not, it automatically restores `Maintenance` back to `Active`.

15. **Q: How are the Dashboard KPI cards calculated?**  
    **A:** All KPIs in `dashboard/index.php` come from live SQL queries using `COUNT(*)`, `SUM(CASE WHEN ...)`, and `COALESCE(SUM(...), 0)` directly against `machines`, `work_orders`, `production_logs`, and `downtime_logs`.

16. **Q: How does CSV export work in `reports/export.php`?**  
    **A:** It verifies `require_role(['Admin', 'Supervisor'])`, sets `Content-Type: text/csv; charset=UTF-8` and `Content-Disposition: attachment`, runs the same date-filtered SQL aggregation query as `reports/index.php`, and writes rows with `fputcsv()` while neutralizing cells starting with `=`, `+`, `-`, or `@` against spreadsheet formula injection.

17. **Q: Why does your logout page do more than just `session_destroy()`?**  
    **A:** In `auth/logout.php`, we clear `$_SESSION = []`, expire the browser session cookie with `setcookie(..., time() - 42000)`, call `session_destroy()`, and on authenticated pages we send `Cache-Control: no-store` so pressing the browser Back button cannot show cached pages.

18. **Q: How did you avoid repeating header, sidebar, and footer HTML on every page?**  
    **A:** We placed them in `includes/header.php`, `includes/sidebar.php`, and `includes/footer.php` and loaded them using PHP `include`. All styling comes from one CSS file: `assets/css/styles.css`.

19. **Q: How is `setup.php` protected once the system is installed?**  
    **A:** In `setup.php`, when accessed through a web browser, it checks `INFORMATION_SCHEMA` to see if the `smartfactory_mes` database and at least one `Admin` user already exist. If so, it locks setup and returns HTTP `403 Forbidden`.

20. **Q: How does `BASE_URL` work so links don't break between XAMPP and other folders?**  
    **A:** In `config/database.php`, `BASE_URL` is automatically calculated by comparing `$_SERVER['DOCUMENT_ROOT']` with the project's folder path, and `url('dashboard/index.php')` prepends `BASE_URL` to every link, redirect, CSS, and JS path.
