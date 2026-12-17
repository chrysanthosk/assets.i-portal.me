---
name: rent-loop
description: Invariants and test recipe for the rent loop (agreements → generated payments → Rent check digest → confirm/not received). Use before changing RentSchedule, RentalPayment, AssetRental, the rent:* commands, RentConfirmationController or payment/agreement controllers.
---

# Rent loop: change safely

Read the "How the rent loop works" section of `CLAUDE.md` first. Then:

## Invariants (a change that breaks one needs the owner's sign-off)
1. A generated payment is unique per `(asset_rental_id, period)`; create with `firstOrCreate`.
   Periods: `YYYY-MM` for monthly, `YYYY-MM#n` for instalments.
2. `reconcile()` only touches *untouched* rows: `pending`, has `period`, no `statement`,
   `reminder_count = 0`. It removes them when the schedule changes, the agreement is
   deactivated or its end date moves earlier; it re-prices them when amount or currency changes.
3. Overdue = `not_received`, or `pending` with `due_date < today`. `isOverdue()` and
   `scopeOverdue()` must agree (a payment due today is not overdue yet).
4. Signed Yes/No links: GET shows a page, only POST applies (mail scanners prefetch GETs).
5. One digest email per run; reminder counters are bumped in a single UPDATE.

## Tests
- Pin time: `Carbon::setTestNow('2026-09-09')` … `Carbon::setTestNow()`.
- Patterns to copy: `tests/Feature/HardeningTest.php` (reconcile), `RentalPaymentTest.php`,
  `RentConfirmationTest.php`, `InstallmentAgreementTest.php`.
- `Mail::fake()` for the digest; assert the recipients and the row count.
- Run `php artisan test --filter='Rent|Payment|Agreement|Installment|Hardening'` while iterating,
  then the full suite.
