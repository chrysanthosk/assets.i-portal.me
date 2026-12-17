---
name: local-preview
description: Start a throwaway local copy of the portal (SQLite file in a scratch folder, demo admin) to look at a UI change in a browser without touching .env or any real database. Use when asked to run, preview or screenshot the app.
---

# Throwaway local preview

Environment variables override `.env` (Laravel's dotenv never overwrites them), so nothing in the
repo changes. Use a scratch directory for the database, never `database/`.

```bash
S=<scratch-dir>; rm -f "$S/preview.sqlite"; touch "$S/preview.sqlite"
export DB_CONNECTION=sqlite DB_DATABASE="$S/preview.sqlite" SESSION_DRIVER=file \
       CACHE_STORE=file QUEUE_CONNECTION=sync MAIL_MAILER=log
php artisan migrate --force -q
php artisan db:seed --class=PortalBootstrapSeeder --force -q
php artisan make:admin --name=Demo --email=demo@example.test --username=demo \
       --password='<generate one; do not echo it back>' --no-interaction
npm run build
php artisan serve --host=127.0.0.1 --port=8123   # run in the background
```

Then sign in at http://127.0.0.1:8123/login. To check both designs and modes without clicking:
`localStorage.setItem('design','glass'); localStorage.setItem('theme','dark'); location.reload()`.
Useful assertions: `getComputedStyle(document.querySelector('.sidebar')).backdropFilter`,
card `backgroundColor`/`borderRadius`, and `document.documentElement.scrollWidth > innerWidth`
(must be false).

Stop the server you started when done, and delete the scratch database.
