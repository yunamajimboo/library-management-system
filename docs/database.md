# Database design

Normalized MySQL schema (InnoDB, utf8mb4). Migrations live in `database/migrations`.

```mermaid
erDiagram
    roles ||--o{ users : has
    categories ||--o{ books : classifies
    publishers ||--o{ books : publishes
    shelves ||--o{ books : "default location"
    books ||--o{ author_book : ""
    authors ||--o{ author_book : ""
    books ||--o{ book_copies : "physical copies"
    shelves ||--o{ book_copies : "located at"
    membership_types ||--o{ members : defines
    members ||--o{ borrowing_transactions : borrows
    borrowing_transactions ||--o{ borrowing_details : lines
    book_copies ||--o{ borrowing_details : "lent as"
    return_transactions ||--o{ return_details : lines
    borrowing_details ||--o| return_details : "returned by"
    books ||--o{ reservations : "reserved title"
    members ||--o{ reservations : places
    book_copies ||--o| reservations : "held copy"
    members ||--o{ fines : owes
    borrowing_details ||--o{ fines : "caused"
    members ||--o{ fine_payments : pays
    fine_payments ||--o{ fine_payment_allocations : splits
    fines ||--o{ fine_payment_allocations : settles
    users ||--o{ audit_logs : performs
```

| Table | Purpose | Key constraints |
|---|---|---|
| `books` | Title-level record (Book ID, ISBN, bibliographic data, cover, replacement cost) | `book_code` unique, `isbn` unique |
| `book_copies` | One row per physical copy, its status, location and acquisition cost | `accession_number` unique, `barcode` unique |
| `authors`, `author_book` | Authors and ordered many-to-many link | `name` unique |
| `publishers`, `categories` | Reference data | `name` unique |
| `shelves` | Location + shelf + rack | unique (location, shelf, rack) |
| `membership_types` | Limits, loan days, renewals, reservations, validity, fine overrides | `code`, `name` unique |
| `members` | Library members and account status | `member_code` unique, `email` unique |
| `borrowing_transactions` | Check-out header (one per desk transaction) | `transaction_no` unique |
| `borrowing_details` | One line per copy lent; due date, renewals, return date | generated `active_copy_id` **unique** → one open loan per copy |
| `return_transactions`, `return_details` | Check-in header and per-copy condition, overdue days and charges | `return_no` unique; one return per loan |
| `reservations` | Title-level queue; held copy when ready | `reservation_no` unique |
| `fines` | Overdue, damaged, lost and manual charges with paid / waived amounts | `fine_no` unique |
| `fine_payments`, `fine_payment_allocations` | Receipts and how each is split across fines | `receipt_no` unique |
| `users`, `roles` | Staff accounts and permission sets (JSON list) | `username`, `email`, `code` unique |
| `audit_logs` | Append-only change log with old/new JSON values | indexed by record, event, time |
| `system_settings` | Typed key/value configuration | `key` unique |
| `sequences` | Locked counters for generated numbers | `name` unique |
| `alerts` | Notifications with de-duplication key | `dedupe_key` unique |

All foreign keys use `RESTRICT` on delete so history can't be orphaned.
