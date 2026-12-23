# AltaRoam — deployment & cut-over

Laravel 13 / PHP 8.3 / MySQL 8. Replaces the WordPress install at altaroam.com.

## Environment

Beyond the usual Laravel settings (`APP_KEY`, `APP_URL=https://altaroam.com`, `DB_*`, `MAIL_*`):

| Key | Purpose |
|---|---|
| `MOBILE_SITE_URL=https://altaroam.com` | Host used inside mobile API payloads (the PWA hard-codes it) |
| `MOBILE_AUTO_SNAPSHOT=true` | Rebuild the PWA snapshot files when content is saved |
| `CONTACT_EMAIL` | Contact-form notifications (messages are always stored in the DB) |
| `CONTACT_FROM` | Sender of those notifications (default `forma@altaroam.com`; its domain must be authenticated in Brevo) |
| `OPENAI_API_KEY` / `GEMINI_API_KEY` (+ `_MODEL`, `AI_PROVIDER`) | AI builders in /admin; optional |
| `LEGACY_DB_*`, `LEGACY_UPLOADS_PATH` | Only needed when running the importer |

Rotate the Brevo API key: the old one is exposed in a WordPress option name.

Production must run with `APP_ENV=production` and `APP_DEBUG=false` (debug pages leak env values and stack traces). Session cookies are `Secure` automatically when `APP_URL` is https (`SESSION_SECURE_COOKIE` overrides).

## First deploy

```bash
composer install --no-dev -o && npm ci && npm run build
php artisan migrate --force
php artisan storage:link          # uploads are served from /storage/uploads
```

The old PWA (`public_html/app/` on WordPress) is retired: do **not** copy it to `public/app/`. `/app` redirects to the homepage and `/app/sw.js` removes the old service worker from phones that installed it (`routes/legacy.php`).

## Content cut-over

1. Put WordPress in maintenance mode.
2. Export the DB **as utf8mb4** (otherwise emoji become `?`):
   `wp db export dump.sql --default-character-set=utf8mb4`
3. Load it into the `legacy` connection database and rsync the old WordPress uploads folder to `LEGACY_UPLOADS_PATH`.
4. `php artisan altaroam:import-legacy` (idempotent; keeps WordPress IDs, copies uploads, maps GPX files).
5. `php artisan altaroam:mobile-snapshot`.
6. Switch DNS / docroot.

Existing app logins (mobile tokens) and WordPress passwords keep working; passwords are re-hashed on first login.

## URLs

- Design images (logo, favicons, page heroes) ship with the code in `public/images/site/`.
- User uploads and imported media live in `storage/app/public/uploads`, served at `/storage/uploads/…`.
- Old WordPress `/wp-content/uploads/…` links 301 to `/storage/uploads/…` (route in `routes/legacy.php`, no folder). This also keeps the current PWA build working: it hard-codes the snapshot URLs under the old path and follows the redirect.

## Web server

The four PWA snapshot files are static and need open CORS and no caching. nginx:

```nginx
location ~ ^/storage/uploads/altaroam-mobile/(routes|content)\.(json|js)$ {
    add_header Access-Control-Allow-Origin "*" always;
    add_header Cache-Control "no-store, no-cache, must-revalidate, max-age=0" always;
    add_header Pragma "no-cache" always;
    add_header Expires "0" always;
    try_files $uri =404;
}
```

(On Apache the generator writes an `.htaccess` into that folder.)

User uploads under `/storage/uploads` are served by nginx directly, so the app's security headers do not reach them. Never execute scripts there and send `nosniff`:

```nginx
# server level (inherited by locations without their own add_header)
add_header X-Content-Type-Options "nosniff" always;
# before the generic \.php$ location
location ~ ^/storage/.*\.(php\d*|phtml|phar)$ { return 404; }
```

### Static asset caching

Vite output in `/build` is content-hashed and the design images in `/images/site` only change with a deploy, so both can be cached for a year. Uploads keep their file names (WordPress-style `YYYY/MM/name-WxH.ext`), so they get a long but not immutable lifetime. Put these **after** the PWA snapshot block above (nginx uses the first matching regex, and the snapshot files must stay uncached):

```nginx
location ^~ /build/ {
    add_header Cache-Control "public, max-age=31536000, immutable" always;
    access_log off;
    try_files $uri =404;
}

location ^~ /images/site/ {
    add_header Cache-Control "public, max-age=31536000, immutable" always;
    access_log off;
    try_files $uri =404;
}

location ~* ^/storage/uploads/(?!altaroam-mobile/).+\.(?:jpe?g|png|gif|webp|avif|svg|ico)$ {
    add_header Cache-Control "public, max-age=2592000, stale-while-revalidate=86400" always;
    access_log off;
    try_files $uri =404;
}
```

On prophet04 these blocks (plus the snapshot CORS block) live in `/etc/nginx/forge-conf/<site-id>/server/altaroam-static.conf`, which Forge includes in the server block and does not overwrite when it regenerates `site.conf`. Locations that set headers drop nginx's server-level `add_header`s, so each block repeats `X-Content-Type-Options`.

Enable gzip/brotli for `text/css application/javascript image/svg+xml application/json` (Forge does by default). Behind Cloudflare these headers are respected by the edge cache as well.

### Queue worker and scheduler

Activity emails (route/report moderation results, EcoSystem join decisions, the editors' digest) are queued on the `database` queue: run a worker (Forge → Queue: `php artisan queue:work --tries=3`) and the scheduler (Forge → Scheduler: `* * * * * php artisan schedule:run`). The scheduler sends `altaroam:editor-digest` every Monday 08:00 Europe/Athens (skipped when nothing waits for review); `php artisan altaroam:editor-digest --dry-run` shows what it would send.

Behind Cloudflare, configure trusted proxies so rate limits (login, contact, mobile API) see the real client IP.

`robots.txt`, `sitemap.xml`, `sitemaps/*.xml`, `llms.txt` and `llms-full.txt` are Laravel routes (routes/seo.php; there is no public/robots.txt). The stock Laravel/Forge nginx block `location = /robots.txt { access_log off; log_not_found off; }` never reaches PHP and turns it into a 404 — make it fall through:

```nginx
location = /robots.txt { try_files $uri /index.php?$query_string; access_log off; log_not_found off; }
```

Before go-live run `php artisan altaroam:preflight` (exit code 1 on any failure; `--json`, `--sample=N`, `--skip-pages`, `--skip-ssl`).

## Tests

`php artisan test` uses the MySQL database `altaroam_testing`.
