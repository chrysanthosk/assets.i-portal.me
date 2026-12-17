---
name: preflight
description: Run this repo's pre-push gate (Pint, PHPUnit, Vite build, CHANGELOG line) before committing or pushing a change to assets.i-portal.me. Use when the user says "ship", "push", "open a PR", or a task is finished.
---

# Preflight (pre-push gate)

Run from the repo root, in this order, and stop at the first failure:

1. `git branch --show-current`: must not be `master`. If it is, create
   `<feature|fix|chore>/<short-description>` first.
2. `./vendor/bin/pint --test`: on failure run `./vendor/bin/pint` on the reported files only.
3. `php artisan test`: SQLite in memory. Report the failing test names and the assertion.
4. `npm run build`: any error blocks the push.
5. `CHANGELOG.md`: add one line under **Unreleased** describing the change for the owner
   (what changes for them, not how).
6. If the Dockerfile changed: `docker build -t assets-portal:check .`, then confirm
   `php -m`, `nginx -t` and `php artisan --version` inside the image.

Never: push without the user's "yes", run `migrate:fresh` / `db:wipe` / `docker compose down -v`,
touch `.env`, or rotate `APP_KEY`.

Report as a short table: step, result, and for failures the first useful line of output.
