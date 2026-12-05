# Library Management System – notes for coding agents

Laravel 13 + MySQL app; no front-end build step (plain Blade, `public/css/app.css`, `public/js/*.js`, Chart.js vendored in `public/vendor`).

* Business rules live in `app/Services` (CirculationService, FineService, ReservationService, InventoryService, AlertService). Controllers stay thin; put new rules in services and wrap state changes in `DB::transaction` with `lockForUpdate`.
* Throw `App\Exceptions\LibraryRuleException` for policy violations; it renders as a friendly error list (or 422 JSON).
* Historical models use `NeverDeleted`; change-tracked models use `Auditable`. Never hard-delete circulation, payment or audit rows.
* Permissions are strings in `App\Support\Permissions`; check them with `can:` middleware / `@can`.
* Settings: add to `App\Support\Settings::definitions()` and they appear in the Settings screen automatically.
* Reports: add a definition and an `r<Name>` builder in `app/Reports/ReportCatalog.php`; filtering, grouping, totals and exports are generic.
* Tests need MySQL (`lms_test` database): `php artisan test`.
