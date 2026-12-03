# Fertilizer Factory Inventory (Raw PHP + MySQL)

## Requirements
PHP 8.0+ (with PDO MySQL), MySQL 5.7+/MariaDB, Apache (XAMPP / WAMP / Laragon is fine).

## Setup (all steps)
1. Copy this folder to `htdocs/inventory` (or `www/inventory`).
2. Import `database.sql` (phpMyAdmin -> Import) - it creates DB `fertilizer_inventory`, tables and seed data.
   Already imported an older version? Run the upgrade scripts you are missing, in this order:
   `upgrade_step4.sql` (from Step 1-2), `upgrade_step5.sql` (from Step 1-4), `upgrade_step7.sql` (from Step 1-5).
   Fresh installs need none of them.
3. Edit `config/config.php` (DB user/password, `base_url`).
4. Open `http://localhost/inventory/install.php` once -> creates admin user. Then DELETE install.php.
5. Login at `http://localhost/inventory/login.php`  ->  admin / Admin@123
6. (Optional, for testing) import `demo_users.sql`, then log in as admin and open `/inventory/demo_data.php` once to load
   45 days of sample activity. **Delete `demo_data.php` and `install.php` afterwards, and deactivate the demo users before real use.**
   Reports (Step 6) need no database changes.

## Folder map (and its Laravel equivalent later)
| Raw PHP                  | Laravel equivalent                    |
|--------------------------|---------------------------------------|
| database.sql             | database/migrations + seeders         |
| config/config.php        | .env + config/*.php                   |
| includes/db.php (PDO)    | Eloquent / DB facade                  |
| includes/auth.php        | Auth + spatie/laravel-permission      |
| includes/functions.php   | helpers, CSRF middleware, Activity log|
| modules/*.php            | Controllers + Blade/Livewire views    |
| includes/header|footer   | resources/views/layouts/app.blade.php |

## What is built
| Step | Pages |
|------|-------|
| 1-2  | Database, login/logout, roles, dashboard |
| 3    | Items, Categories, Vendors, Stores, Users, My Password |
| 4    | Stock engine (`includes/stock.php`), GRN create / inspect / accept, Opening Balance, Stock Position, Stock Ledger |
| 5    | Indent -> Approval -> Issue, printable Issue Slip + Gate Pass, Issue Register, Batch & Expiry report, FEFO issuing |
| 6    | 13 reports with filters, on-screen view and export to Excel (.xlsx), PDF and CSV |
| 7    | Tanks, tank dips, stockpile surveys, book-vs-measured reconciliation, Production Use (consumption), Stock Transfer, Physical Stock Count |

## How stock works (important)
* Stock changes ONLY through `stock_in()` / `stock_out()` in `includes/stock.php`.
* Each call updates the balance (`item_stocks`) and writes a history row (`stock_ledgers`) in ONE transaction,
  with the balance row locked, and refuses to go below zero.
* GRN flow: Store Keeper creates GRN (stock unchanged) -> Store Officer inspects -> accepted quantity is posted to stock.
* Go-live: enter existing stock once via Opening Balance.

## Indent -> Issue workflow (Step 5)
1. Anyone with store access raises an **Indent** (department + items). Stock is not touched.
2. A **Store Officer** approves (can reduce quantities, or reject with a reason). **Nobody can approve an indent they raised themselves.**
3. The store **issues** against the approved indent - fully or in parts. Each issue reduces stock via `stock_out_fefo()`.
4. Batch/expiry items are issued **First-Expiry-First-Out**; **expired batches are never issued**.
5. An issue is all-or-nothing: if any line fails (e.g. not enough stock) nothing is issued.
6. The **Issue Slip** is printable; tick "Gate Pass" when material leaves the premises.

## Reports (Step 6)
Reports > pick a report > set filters > view on screen, or download as **Excel**, **PDF** or **CSV**.
Excel and PDF are produced by small built-in writers (`includes/xlsx.php`, `includes/pdf.php`) - no Composer, no extensions.
| Report | Who | Notes |
|---|---|---|
| Stock Statement | officer+ | closing balance by store / category, **as of any date**, low-stock filter |
| Stock Valuation | manager+ | weighted-average GRN price x balance |
| Bin Card / Item Ledger | officer+ | one item, one store: opening balance, receipts, issues, running balance |
| Non-moving / Dead Stock | officer+ | stock not issued for N days |
| Batch & Expiry | officer+ | expired / expiring batches |
| Consumption by Item | officer+ | indent issues + production use |
| Consumption by Department | officer+ | includes plant units for production use |
| ABC Analysis | manager+ | A = top 80% of consumption value, B = next 15%, C = rest |
| GRN / Issue / Transfer Register | officer+ | line-by-line registers |
| Bulk Reconciliation History | manager+ | book-vs-measured adjustments |
| Audit Trail | admin | who did what, when |
Every report is limited to the stores the logged-in user may use. Adding a report = one definition in `includes/reports.php`.

## Demo users (`demo_users.sql`) - password for ALL: `Demo@1234`
| Username | Role | Scope |
|---|---|---|
| `admin` | Admin | everything (password set by install.php) |
| `mgr.tspcl`, `mgr.dapfcl` | Manager | all stores; approve counts, reconciliations, valuation / ABC |
| `officer1.tspcl`, `officer2.tspcl` | Store Officer | all TSPCL stores |
| `officer1.dapfcl`, `officer2.dapfcl` | Store Officer | all DAPFCL stores |
| `sp.` `chem.` `rm.` `bag.` `fg.` `fuel.` `tools.` `gen.` `med.` + `tspcl` or `dapfcl` | Store Keeper | only that store, e.g. `rm.tspcl` = TSPCL Raw Material Store |
Two officers and two managers per site exist so the "someone else must approve / receive" rules can be tried out.

## Bulk raw materials - TSPCL / DAPFCL (Step 7)
* **Tanks** (manager): define acid tanks with capacity. Only items flagged "Bulk raw material" can be stored in tanks.
* **Tank / Pile Readings**: store staff record tank dips (acids) and stockpile surveys (rock phosphate).
* The page compares **book stock** (ledger at the end of the reading date) with **measured stock**. A Manager can post the
  difference as a gain/loss with a reason; each adjustment is logged in `bulk_reconciliations` and cannot be applied twice.
* **Production Use**: record daily consumption (date, shift, plant unit). Uses oldest-batch-first, never goes negative.

## Stock Transfer (Step 7)
pending -> **dispatch** (store officer; stock leaves the source, batches recorded) -> in transit -> **receive** (destination
store, by a different person than the dispatcher; stock enters the destination with the same batches). Receiving less
than was sent records a shortage and needs a note. Only managers/admins may transfer between factories.

## Physical Stock Count (Step 7)
Officer starts a count (snapshot of system stock) -> store staff enter counted quantities (and any extra item found) ->
officer submits -> a **different** manager approves -> only the DIFFERENCE is posted as ADJUST_IN / ADJUST_OUT.
One open count per store at a time.

## Roles
store_keeper (own store: GRN, indent, issue, count entry, dips, production use, transfer receive) < store_officer (inspect GRN, approve indents, masters, opening balance, dispatch transfers, start/submit counts) < manager (stores, tanks, approve counts, reconciliation adjustments) < admin (users)

## Roadmap
- Step 8: Migrate to Laravel (map is in the table above)
