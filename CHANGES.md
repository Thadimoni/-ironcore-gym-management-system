# Ironcore fixes: what changed

Copy these files over your project (same paths). Nothing here touches CSS.

## You still need to do by hand
1. DELETE from the web root: `session-backup/`, `test.php`, `test_connection.php`, `test_db_values.php`,
   `ironcore_database.sql`, `ironcore_schema.sql` (re-export a fresh plain-text schema and keep it outside the web root).
2. Run `migrations/001_sync_schema.sql` on your deployed database (adds session_version, payment_type,
   target_plan_id, login_attempts, password_reset_attempts, and the unique pending-subscription index).
   The migration keeps each member's latest pending subscription and marks older duplicates cancelled,
   failing any associated pending payments so the index can be created safely.
3. Add to your real `config.local.php` (see `config.local.example.php`):
   `define('DEMO_PAYMENTS', true);` locally, and `APP_BASE_URL` for production.
   Without DEMO_PAYMENTS the payment pages return 403 (this is the safe default).

## Changed files
- config.php, config.local.example.php, demo-guard.php: timezone, APP_BASE_URL/DEMO_PAYMENTS from local config, one shared payment guard
- database.php: DB session timezone
- payment-checkout.php, process-demo-payment.php, retry-payment.php: use demo-guard.php; term dates now start on payment;
  checkout refuses cancelled/expired subscriptions
- .htaccess: denies .sql/.lock/test files/vendor/session-backup, adds security headers
- dashboard.php, admin-dashboard.php, admin-subscriptions.php: expired memberships show as expired / aren't counted active;
  admin cancel voids pending payments; no raw DB errors shown
- book-class.php: plan must include classes (Premium/Elite, edit `$classPlans`), membership must cover class date, debug log removed
- membership.php: Elite benefits list now includes group classes
- subscribe.php: member can switch plan while pending; stale pending rows expire; duplicate-submit safe
- subscription-success.php: shows correct state for already-paid members
- logout.php, forgot-password.php, script.js: small cleanups

## Round 2
- notify.php (new): `createNotification()` helper. Notifications are now created on payment success/failure, class booked,
  booking cancelled, class cancelled by admin, and admin activate/cancel/extend of a subscription.
- mark-notifications-read.php (new) + dashboard.php: "MARK ALL AS READ" button (POST + CSRF).
- admin-schedules.php: setting a session to Cancelled cancels its bookings and notifies each member;
  setting it to Completed marks remaining bookings as attended.
- admin-classes.php: changing capacity updates open slots on upcoming sessions, refuses to go below existing bookings,
  runs in one transaction, and reports "Class not found" instead of silently succeeding.
- login.php: per-IP limit (30 failures / 15 min across all emails), earlier failures cleared on successful login, old attempt rows pruned.
- forgot-password.php: old attempt rows pruned.
- script.js: removed dead contact-form/data-plan code that matched no element.
- style.css: trimmed (see CSS-CLEANUP-REPORT.md).
