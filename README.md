# CinePass — Cinema Hall Ticket Booking Website

A production-quality, multi-page, server-rendered cinema ticket booking web application built with **PHP 8+**, **MySQL (PDO)**, **HTML5**, **CSS3**, and **vanilla JavaScript (ES6+)** with zero frameworks or external runtime dependencies (other than Google Fonts with system fallbacks).

---

## 1. Setup Steps (XAMPP / WAMP / LAMP)

1. **Place the project folder**:
   Copy the `cinema/` folder into your web server document root (for XAMPP on Windows: `C:\xampp\htdocs\cinema\`).
2. **Start Apache & MySQL**:
   Start Apache and MySQL from the XAMPP/WAMP control panel (or ensure your local `MySQL80` service is running).
3. **Import `database.sql`**:
   - Via **phpMyAdmin**: Open `http://localhost/phpmyadmin`, click **Import**, choose `cinema/database.sql`, and click **Go**.
   - Via **MySQL CLI**:
     ```bash
     mysql -u root -p < database.sql
     ```
   The script creates the `cinema` database (`utf8mb4_unicode_ci`), drops/recreates all 7 tables cleanly, and inserts sample screens, movies, 7-day rolling shows, users, bookings, and audit logs.
4. **Configure Database Credentials**:
   Set the `CINEMA_DB_PASS` environment variable (recommended) or edit `includes/db.php` (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`) to match your MySQL credentials.
   Example for PowerShell + PHP built-in server:
   ```powershell
   $env:CINEMA_DB_PASS = "your_mysql_password"
   php -S 127.0.0.1:8000
   ```
5. **Open the Site**:
   Visit `http://localhost/cinema/` in your browser (or `php -S 127.0.0.1:8000` inside `cinema/`).

---

## 2. Seed Credentials

These accounts are for local development and testing only. The Railway entrypoint requires a separate `CINEMA_ADMIN_PASSWORD` and applies it to the seeded admin account before starting the public service.

| Role | Email | Password | Notes |
| --- | --- | --- | --- |
| **Admin** | `admin@cinema.test` | `Admin@123` | Full access to `/admin/` |
| **User** | `meera@cinema.test` | `User@123` | Has confirmed & cancelled bookings |
| **User** | `manoj@cinema.test` | `User@123` | Confirmed spend > ₹1,000 |
| **User** | `maya@cinema.test` | `User@123` | Confirmed booking |
| **User** | `mayank@cinema.test` | `User@123` | Devanagari name (`मयंक शर्मा`) |
| **User** | `aarav@cinema.test` | `User@123` | Confirmed & cancelled bookings |
| **User** | `priya@cinema.test` | `User@123` | Inactive user (no recent bookings) |
| **User** | `rohan@cinema.test` | `User@123` | Has expired & inactive-movie tickets |

---

## 3. Deploying on Railway

1. Create a Railway project from this GitHub repository and add a MySQL service.
2. In the app service's Variables, reference the MySQL service's `MYSQLHOST`, `MYSQLPORT`, `MYSQLDATABASE`, `MYSQLUSER`, and `MYSQLPASSWORD` variables. The app supports these names directly or the equivalent `CINEMA_DB_HOST`, `CINEMA_DB_PORT`, `CINEMA_DB_NAME`, `CINEMA_DB_USER`, and `CINEMA_DB_PASS` names.
3. Add `CINEMA_ADMIN_PASSWORD` as a Railway secret with at least 12 characters. Do not use the local demo password. The service will refuse to start on Railway if this variable is missing or too short, and it updates the seeded admin password on every start.
4. Deploy the app service. On its first start, it imports `database.sql` when the database has no `users` table.

Railway builds the included `Dockerfile` and provides the web port through `PORT`. Keep database credentials and the admin password in Railway Variables; never commit them to the repository.

---

## 4. Folder Map

```text
cinema/
├── index.php             # Home: Now Showing / Coming Soon film strip carousel + filters
├── movie.php             # ?id=  Movie details + showtimes grouped by cinema day
├── seats.php             # ?show=  Seat map, quick-pick, 12s live polling, ticket stub
├── book.php              # POST only: atomic transaction booking + duplicate-submit guard
├── ticket.php            # ?code=  Printable ticket with local QR code (owner or admin only)
├── my-tickets.php        # Logged-in user's bookings (paginated 10/page)
├── login.php             # Sign in with 5-fail lockout & safe internal next redirect
├── register.php          # Registration with auto-login
├── logout.php            # POST + CSRF logout
├── admin/
│   ├── index.php         # KPI cards, 7-day bar chart, occupancy bars, top movies
│   ├── movies.php        # Filter/sort/paginate/export, add/edit, activate/deactivate
│   ├── shows.php         # Schedule/edit (locks time/screen when booked), overlap check, cancel
│   ├── screens.php       # Add/edit hall dimensions + live mini grid preview
│   ├── bookings.php      # Search/filter/export, view details, cancel future bookings
│   ├── users.php         # Search/filter/export, history, block/unblock, role toggle, unlock
│   ├── reports.php       # 8 ready-made reports + custom Report Builder
│   ├── export.php        # Streaming UTF-8 BOM CSV export with formula neutralisation
│   └── audit.php         # Read-only filterable audit log viewer
├── includes/
│   ├── db.php            # Config, PDO singleton, Asia/Kolkata timezone, helpers
│   ├── auth.php          # require_login(), require_admin(), csrf_token(), csrf_check()
│   ├── header.php        # Shared <head>, public & admin nav, booking progress bar
│   ├── footer.php        # Shared footer, toast region, confirm dialog, scripts
│   └── query_builder.php # Whitelist-based query & preset report engine
├── assets/
│   ├── style.css         # Mobile-first dark theatre + ticket design system
│   ├── seats.js          # Seat grid interactions, quick-pick, polling, sessionStorage
│   ├── admin.js          # Confirm dialogs, Report Builder rule cloning, print
│   ├── qr.min.js         # Local MIT-licensed qrcode-generator library
│   └── img/
│       ├── poster-fallback.svg
│       └── favicon.svg
├── .htaccess             # Blocks directory listing, includes/, database.sql, README.md
├── database.sql          # Re-runnable schema + seed data
└── README.md
```

---

## 5. How to Add a New Report Field to `includes/query_builder.php`

Open `includes/query_builder.php`, find `qb_datasets()`, choose the target dataset (`users`, `bookings`, `shows`, `movies`, or `audit`), and add **one line** to its `'fields'` array (plus optionally `'export_columns'` if you want it in CSV exports):

```php
'language' => [
    'sql'   => 'm.language',
    'type'  => 'text',       // text | number | date | datetime | enum
    'agg'   => false,        // true if using COUNT/SUM/AVG (routed to HAVING)
    'label' => 'Language',
],
```

That automatically enables the field in:
- Report Builder field dropdown & operator filtering,
- Server-side type validation & prepared parameter binding,
- Sorting (`ORDER BY`), and
- Streaming CSV export (`admin/export.php`).

---

## 6. Manual Test Sheet

1. **Public Browsing & Time Rules**
   - Verify `Now Showing` vs `Coming Soon` tabs and language/genre filter chips on `index.php`.
   - Verify after-midnight show (`00:30 AM`) appears under the previous cinema day and reads `Tonight 12:30 AM` on `movie.php`.
   - Verify shows within 15 minutes show `Booking closed` and sold-out shows show `Sold out`.
2. **Seat Selection & Concurrency**
   - Guest selects seats on `seats.php?show=...`, clicks `Sign in to Book`, logs in, returns to `seats.php`, and confirms selection is restored from `sessionStorage`.
   - Test quick-pick buttons (`2 together`, `3 together`, `4 together`, `Best available`, `Back row`) and confirm groups never cross the aisle.
   - Attempt to select a 9th seat → blocked with `Max 8 seats per booking` toast.
   - Open the same show in two browser sessions (User A & User B), select the same seat in both, submit User A first, then User B → User A succeeds; User B rolls back cleanly with `"Seat X was just taken. Please pick another."` and remaining seats kept.
   - Double-click `Confirm Booking` or refresh/Back after booking → only one booking created (`request_token` guard).
3. **Ticket & Auth Security**
   - User A tries to open User B's `ticket.php?code=...` → HTTP 404.
   - Enter wrong password 5 times on `login.php` → account locked for 10 minutes; admin unlocks via `admin/users.php`.
   - Non-admin visits `admin/index.php` or `admin/export.php?dataset=users` → HTTP 403.
   - Submit `login.php?next=https://evil.com` → redirects to `index.php` (open redirect blocked).
4. **Admin CRUD & Reports**
   - Schedule overlapping show on the same screen (within movie duration + 15 min gap) → rejected.
   - Edit a show with existing confirmed bookings → movie, screen, and time locked; price editable.
   - Edit a screen with future confirmed bookings → rows/seats/aisle locked.
   - Attempt to cancel a booking whose show has already started → denied.
   - Attempt to self-block/self-demote or demote the last admin → denied.
   - Run Report Builder: `Users` where `Name starts with M` AND `Joined Date > 2026-01-01` AND `Total Spent > 1000` → matches Meera & Manoj; export CSV and confirm UTF-8 BOM + formula neutralisation.
   - Tamper `rules[0][field]=password_hash` or `rules[0][op]=sql` in URL → HTTP 400 `Invalid rule`.
5. **Responsive & Print Checks**
   - Test at `320px`, `360px`, `390px`, `768px`, `1024px`, `1440px` widths (portrait & landscape) with zero page-level horizontal overflow; confirm seat grid scrolls inside `.seat-map-scroll` while screen graphic stays fixed.
   - Print `ticket.php` and `admin/reports.php` → nav/filters hidden cleanly.
