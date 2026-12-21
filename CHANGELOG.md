# Changelog

Notable changes to assets.i-portal.me, newest first. Dates are merge dates; numbers are
GitHub pull requests. Add an entry to **Unreleased** with every PR.

## Unreleased

- Year-end pack: choose the countries to include. Only Cyprus is ticked to start with.
- Security updates: all PHP and npm packages moved to current releases within their version limits
  (Laravel 13.48, Symfony 8.2, Guzzle 8.8, Vite). `composer audit` and `npm audit` are clean.
- Reports > Year-end pack: one ZIP per year for the accountant with a PDF summary (profit and loss,
  months, expense categories, deposits held, yield), CSV files and the receipts. For the portfolio
  or one property. Adds `dompdf/dompdf`.
- Reports: choose one property (or click it in the table) to see its own figures by month, yield,
  and every rent payment and expense behind them. The CSV then lists those lines.
- Agreements: when a contractual rent increase falls due, "Apply increase" on the agreement sets the
  new rent (prefilled from the percentage, editable) and updates the open payments from that date.
- Agreements that renew automatically now do: on the renewal day the end date moves on a year, so
  rent keeps being expected. The stored contract's expiry moves with it, the change is in the audit
  log and "Renewed to …" shows on the dashboard for 30 days. Untick "Renews automatically" to stop it.
- Agreements table: Deposit column with the amount and whether it is held or returned (and when).
- Rent check > Match bank statement (optional, Settings > Portal, off by default): upload a CSV
  export of the bank account (English or Greek headers; amount or credit/debit columns), the
  incoming amounts are matched to open rent by amount, tenant name and date, and the ticked
  matches are confirmed as received on the bank date. The file is not stored.
- Reports > Yield: per property and for the portfolio, the rent contracted today for a full year
  against the purchase price and against the latest government valuation on the title deed, and
  the year's net (income minus expenses) against the purchase price, in the base currency.
- Agreements: renewal and rent increase terms (renews automatically, notice in months, increase %
  every N months) and the security deposit (amount, received on, returned on). The contract
  reader fills them in. New "Agreements coming up" card on the dashboard and a section in the
  weekly digest: agreements ending or renewing (with the notice deadline), rent increases falling
  due, and deposits to return after a tenancy ended. Agreements page shows the deposits held.
  Fixed a broken table header tag on the Agreements page.
- Expenses > Read a bill or receipt: upload a PDF or photo (common expenses, insurance, property
  tax, repairs, agent invoices) and Claude fills the expense form for you to check. The file is
  filed with the property's documents as an Invoice and linked from the expense (paperclip).
  New nullable column `asset_expenses.asset_document_id`.

- Reports: "By date received" / "By month due" switch. By month due places paid rent in the
  month it fell due, so months with no rent recorded stand out even when rent was confirmed
  late; the CSV follows the choice. Fixed a broken table header tag in the By month card.

- Settings > Owner entities: "This is me" marks the owner that is you personally; the tax
  return page no longer asks you to check those properties (companies are still flagged).
- Tax return: a year without rent says so instead of "every property is in Cyprus".
- Owner entities table: fixed a broken table header tag.

- **Properties > Tax return**: section Γ (rents) of the Cyprus income tax return prepared
  from the year's data: one row per agreement for properties in Cyprus (others are listed
  as not included), columns 1–13 at your ownership share in EUR, click-to-copy values,
  totals, a GHS 2.65% estimate, rent due or received basis, warnings for missing data and a
  CSV export. New property fields for it: tax property code, construction completion date
  and building cost without land; new expense category "Loan interest" (column 13).

- **Logo**: a roofline over three rising bars on the brand tile, in the sidebar and on the
  sign-in pages (it replaces the first letter of the portal name). Favicon (SVG + ICO),
  phone home-screen icons and a web app manifest named after the portal. Icons are
  regenerated with `python3 scripts/brand/generate-icons.py`.

- Tenants > Fill from contracts: reading contact details now runs in the background (the
  button returns at once; the result and any problems show on the Tenants page). Only
  tenants with missing details are looked at, each contract is read once, and a contract
  that was already read is not sent to the API again.
- Reports: the yearly report reads each table once and uses indexes (new index on payments'
  paid date); 31 December is counted correctly on every database.
- Search boxes (properties, tenants, audit log) match `%` and `_` literally.
- Removed an unused event provider and listener (auth events are audited in
  `AppServiceProvider`).

- **Liquid Glass design** (opt-in): Profile > Appearance offers Classic or Liquid Glass, saved
  per user and applied before first paint on every page (login included). Classic is
  unchanged. See `docs/theme.md`.
- Docker image: build toolchain, git, unzip, the MySQL client and Composer are no longer in
  the runtime image, and perl is removed, so image scanners (Inspector) have no perl or wget
  packages to flag. The image is also smaller.
- Rent check: a payment due today is no longer shown as overdue (it matched neither the
  counters nor the overdue filter). Editing an agreement's currency now updates its pending
  payments; deactivating it or moving its end date earlier removes the pending payments it
  no longer covers.
- Agreement, payment and expense currencies must be 3-letter codes and are stored upper-case.
- Users: creating, editing and deleting users is written to the audit log; an admin password
  reset also clears the user's old 2FA recovery codes.
- Reports CSV: a property name that starts like a formula is exported as plain text.
- Claude Code project setup: shared `.claude/settings.json` (Pint on edit, safe allowlist,
  `.env` unreadable), a `laravel-reviewer` agent, and skills for preflight, rent loop,
  theme and local preview.

- Backup installer creates a systemd timer when the host has no cron daemon (the
  production host had none, so the nightly backup never ran).

- CI: second job runs the migrations (including a rollback and re-run) and the whole
  test suite on MySQL, the production engine; the first job stays on SQLite.
- 2FA setup: the QR code is rendered on the server as inline SVG. The secret no longer
  leaves the server (previously an external QR image service received it).
- This changelog.

## 2026-09-09

- **Full review** (#49): agreement edits reconcile pending generated payments; base
  currency and FX caches invalidate on save; statement upload on instalment agreements
  attaches to the right instalment; last Admin cannot be deleted or demoted; email-change
  OTP throttled; deleting a property removes its files; trusted proxies for HTTPS behind
  the reverse proxy; nested table-row forms replaced; wording, wrapping and accessibility
  fixes; README and CLAUDE.md rewritten.
- **Rent check digest** (#48): one daily email listing every payment waiting for an
  answer, Yes/No links per row, instead of one email per payment.
- **Per-agreement due day, Greek leases** (#47): each agreement has its own due day; the
  contract reader handles Greek leases and transliterates names and places; the first
  monthly payment is never due before the agreement starts.
- Bootstrap 5 pagination; sidebar cannot scroll sideways (#46).

## 2026-09-08

- Mobile: feed rows wrap on phones, whole-day lateness, full-width stat tiles,
  Outstanding shown as one converted total (#45, #44).
- Currency selects come from settings and in-use currencies, including AED (#43).
- Tenants: **Fill from contracts** links agreements to tenant records and reads contact
  details from the filed contracts (#42); a typed tenant name creates the tenant (#41).
- Dashboard: rent received this year, collection rate, net for the year (#40).
- Payments already due this year are backfilled when an agreement is created or saved;
  the Rent check "Generate" button catches up missing ones (#39).
- **Instalment schedules and contract import** (#38): agreements can be paid monthly (in
  advance or the month after) or in dated instalments repeating every contract year;
  upload a contract PDF and the terms are proposed; deploy script confirms the timezone.
- Dashboard totals converted to the base currency; statement upload from the property
  page creates the month's payment itself (#37).
- **Dubai deeds and manager statements** (#36): DIFC/DLD title deeds; upload a
  short-let manager's statement and the net payout replaces the payment amount;
  Currencies & FX shows when a second currency is in use.
- **Major upgrades** (#35): Laravel 13, PHPUnit 13, Spatie Permission 8, Google2FA 3,
  Vite 8, PHP 8.5, Node 22; password dictionary lazy-loaded (main bundle 900 kB → 85 kB).
- **Slimdown** (#34): Docker-only scripts (bare-metal install removed), dead views and
  flows removed, one property validation rule set, cached settings, fewer queries.
- Backup dumps omit GTID markers (#33).
- **Property page rebuilt** with tabs; weekly document-expiry digest; richer P&L report
  with monthly breakdown and collection rate (#32).
- **Ops hardening** (#31): MySQL no longer published on the host; `backup.sh` dumps the
  database and archives uploads with retention and an optional off-server copy, with a
  cron installer; legacy agreement year/month columns dropped; public registration
  removed; one-off payment form hidden; dashboard monthly rent bug fixed.

## 2026-09-07

- Mobile toolbars and stat tiles (#30).
- **Portal re-skin** (#29): custom Bootstrap 5 shell modelled on the techfin portal,
  dark/light tokens, Inter, off-canvas sidebar on phones, attention bell, new dashboard.
- Deed schema fixes for the Anthropic structured-output validator (#27, #28).
- **Property form redesign**: one sectioned form for create and edit (#26).
- **Simple mode**: multi-user and bookkeeping modules hidden unless Advanced is on (#25).
- **Title deed import**: upload a scanned Cyprus Land Registry sheet, Claude extracts it,
  review, create the property with the scan attached (#24).
- Sidebar rebuilt on AdminLTE 4 classes with grouped sections (#23).
- **Rent confirmation loop** (#22): monthly payments generated from agreements, reminder
  emails with signed Yes/No links, "awaiting confirmation" page, scheduler in the
  container, SMTP settings applied to all outgoing mail.
- Deploy preflight: creates `.env`, persists `APP_KEY`, resolves port clashes (#19–#21).

## 2026-06-26

- Tenants, rental payments with arrears, expenses, P&L reports with FX, document
  lifecycle with expiry reminders, health endpoint, backups, admin 2FA enforcement,
  observability tests, schema cleanup, documentation, end-to-end smoke scripts (#6–#18).

## 2026-01-20

- Initial portal: assets, rental income, users and permissions, 2FA, SMTP, audit log,
  AdminLTE UI (#1–#5).
