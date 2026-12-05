# Library Management System

A complete, database-backed library management system built with **Laravel 13 (PHP 8.3+)** and **MySQL 8 / MariaDB 10.6+**.
It covers inventory with per-copy tracking, circulation, reservations, members, fines, reporting, alerts,
role-based access control and a tamper-proof audit trail. Every screen reads and writes the database; every
circulation action updates inventory and member records inside a database transaction.

## Modules

| # | Module | Highlights |
|---|--------|-----------|
| 1 | Dashboard | 10 live KPIs (titles, copies, available, borrowed, overdue, members, borrowed/returned today, reserved, unpaid fines) and 5 charts (monthly borrow/return trend, overdue trend, most borrowed books, most active members, inventory by category) each with a table view. |
| 2 | Book inventory | Titles and **physical copies stored separately**. Auto Book ID (`BK-000001`) and accession numbers (`ACC-000001`) per copy. ISBN, authors, publisher, year, edition, category, location/shelf/rack, cover upload, replacement cost. Copy status: available, borrowed, on hold, damaged, lost, for repair, withdrawn. Code 128 barcode + QR code labels. Search/filter by title, author, ISBN, category, availability. Excel/CSV import (validated all-or-nothing) and export. |
| 3 | Check-out | Find member by ID/name (scanner friendly), scan several copies, live eligibility checks, automatic due date from the membership type, borrowing limits, block on overdue books / unpaid fines, printable receipt, full history. |
| 4 | Check-in | Scan copy → loan found automatically; overdue days, grace period and fine computed; condition (good / damaged / lost / for repair) with editable charges; partial returns; printable receipt; return history. |
| 5 | Reservations | Queue per title by request date; returned copies are put **on hold** for the first member and the member is notified; hold and queue expiry; librarian cancellation; pending / ready / fulfilled / cancelled / expired tracking. |
| 6 | Members | Auto Member ID (`MEM-000001`), contact details, membership types (Student, Faculty, Employee, External) with their own limits, loan periods, renewals, fine rates and validity. History, overdue, fines, account status, renewal, suspension, deactivation, printable library card. |
| 7 | Fines | Configurable daily rate, grace period, cap, damage %, lost processing fee. Partial and full payments allocated oldest-first, official receipts, manual charges, waivers, cancellations and payment reversals (never deletes). |
| 8 | Reports | 32 reports in 5 groups (inventory, circulation, members, financial, management) – date ranges, search, sorting, grouping with subtotals, totals, print layout, **Excel / CSV / PDF** export, drill-down to the underlying records. |
| 9 | Alerts | Due soon, overdue, reservation ready, membership expiring, unpaid penalties, low inventory, frequently requested. In-app inbox; optional e-mail to members. |
| 10 | Roles | Administrator, Librarian, Library Assistant, Management – plus custom roles with a permission editor (22 permissions). |
| 11 | Audit trail | Who/when/what with previous and new values for books, copies, members, fines, payments, settings, users, roles; checkout/return/payment/adjustment events. Append-only. |
| 12 | Configuration | Library information, loan policy, fine policy, reservation periods, alert thresholds, numbering prefixes, receipt/report format, membership types, categories, locations/shelves, authors, publishers, users, roles. |

## How to run it on your computer

### 1. Install the prerequisites

| Tool | Version | How to get it |
|------|---------|---------------|
| PHP | 8.3 or newer, with `pdo_mysql`, `mbstring`, `gd`, `intl`, `zip`, `xml` | Windows / macOS / Linux: the one-line installer at <https://php.new> (also installs Composer). Or Laragon / XAMPP on Windows, `brew install php` on macOS. |
| Composer | 2.x | Included with php.new, or <https://getcomposer.org> |
| MySQL | 8.0+ (or MariaDB 10.6+) | XAMPP / Laragon, MySQL Installer, `brew install mysql`, or `sudo apt install mysql-server` |
| Git | any | <https://git-scm.com> |

Node.js is **not** required: there is no front-end build step. SQLite is not supported.

Check them: `php -v`, `composer -V`, `mysql --version`.

### 2. Get the code and install packages

```bash
git clone https://github.com/yunamajimboo/library-management-system.git
cd library-management-system
composer install
```

### 3. Create the database

```sql
-- in the MySQL client (mysql -u root -p) or phpMyAdmin
CREATE DATABASE lms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'lms'@'localhost' IDENTIFIED BY 'choose-a-password';
GRANT ALL ON lms.* TO 'lms'@'localhost';
```

(With XAMPP/Laragon you can simply use the `root` user and its password.)

### 4. Configure the app

```bash
cp .env.example .env          # Windows cmd: copy .env.example .env
php artisan key:generate
```

Open `.env` and set:

```
DB_DATABASE=lms
DB_USERNAME=lms
DB_PASSWORD=choose-a-password
LMS_ADMIN_PASSWORD=your-admin-password
```

### 5. Create the tables and starting data

```bash
php artisan migrate --seed                   # tables, roles, settings, membership types, categories, shelves, admin user
php artisan db:seed --class=DemoSeeder       # optional: sample books, members and a year of transactions
php artisan storage:link                     # lets uploaded book covers display
```

### 6. Start it

```bash
php artisan serve
```

Open <http://127.0.0.1:8000> and sign in:

| Username | Password | Role |
|----------|----------|------|
| `admin` | the `LMS_ADMIN_PASSWORD` you set (`password` if you left it out) | Administrator |
| `librarian`, `assistant`, `management` | `password` (only if you ran the DemoSeeder) | one per role |

Change passwords under the ⚙ icon at the top right.

To start over with a clean database: `php artisan migrate:fresh --seed`.

### Troubleshooting

* **"could not find driver"**: enable `extension=pdo_mysql` in your `php.ini`.
* **"Access denied for user"**: the `DB_USERNAME` / `DB_PASSWORD` in `.env` don't match MySQL.
* **Blank page or 500 error**: set `APP_DEBUG=true` in `.env` and look at `storage/logs/laravel.log`.
* **Port 8000 in use**: `php artisan serve --port=8080`.

### Sample data (optional)

```bash
php artisan db:seed --class=DemoSeeder
```

Adds ~120 titles / ~350 copies, 150 members and 11 months of real transactions created through the same
services the UI uses. It also creates one account per role (`librarian`, `assistant`, `management`, password
`password`). Don't run it on a production database.

### Scheduled jobs

Reservation expiry and alerts run from `php artisan lms:daily`. Add the Laravel scheduler to cron:

```
* * * * * cd /path/to/lms && php artisan schedule:run >> /dev/null 2>&1
```

If no cron is configured, the job still runs the first time someone opens the dashboard each day, and
**Alerts → Check now** runs it on demand.

### E-mail

Set `MAIL_*` in `.env` and enable *E-mail alerts to members* in Settings to e-mail due-date, overdue,
reservation-ready, membership-expiry and unpaid-fine notices.

## Business rules (defaults – all configurable)

* Due date = check-out date + the membership type's loan days (optional: move weekend due dates to Monday).
* Overdue days = calendar days after the due date. Charged days = overdue days − grace period.
  Fine = charged days × rate (membership type rate, else system rate), capped at the copy's replacement cost.
* Damaged = 50 % of replacement cost; lost = replacement cost + processing fee. Staff can override at check-in.
* Borrowing is blocked when the member is suspended/deactivated/expired, has overdue books, has unpaid fines above
  the configured limit, or would exceed the type's book limit.
* Reservations are allowed only when no copy is on the shelf. Holds last 3 days; queue entries expire after 30 days.
* Renewals: up to the type's limit, not when overdue, not when others are waiting.
* Nothing historical is deleted: transactions are cancelled, payments reversed, fines waived/cancelled,
  books/members/users deactivated. Models enforce this and the audit table is append-only.

## Data integrity

* Every check-out, return, payment, reversal, reservation change and inventory adjustment runs in a DB
  transaction with `SELECT … FOR UPDATE` row locks on the member, copies and fines involved.
* A unique index on a generated column guarantees a copy can never be on two open loans, even under concurrency.
* Unique indexes on Book ID, ISBN, accession number, barcode, Member ID, member e-mail and every document number.
* Numbers come from a locked `sequences` table, so they are gap-free and never duplicated.

See [docs/database.md](docs/database.md) for the schema.

## Tests

```bash
mysql -e "CREATE DATABASE lms_test"
php artisan test
```

24 feature tests cover limits, blocking rules, fines with grace periods, lost/damaged charges, partial returns,
cancellation, renewals, reservation holds and expiry, payment allocation/reversal/waivers, audit immutability,
role restrictions and rendering of every page and report. CI runs them on GitHub Actions against MySQL 8.
