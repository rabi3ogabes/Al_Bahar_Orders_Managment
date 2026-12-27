# Deployment

## Topology (production)

| Component | Recommendation |
|---|---|
| App image `albahar/app:<tag>` | ≥ 2 replicas behind a TLS load balancer; same image runs `app` (PHP-FPM), `queue`, `scheduler`, `reverb` |
| Web | Nginx (`docker/nginx/default.conf`) in front of PHP-FPM; `/app/` proxied to Reverb as WebSocket (WSS at the load balancer) |
| PostgreSQL 16 | Managed service with PITR (WAL archiving), daily snapshots, `pg_trgm` extension enabled |
| Redis 7 | Managed, AOF on; used for cache, queues, locks, sessions |
| Object storage | S3-compatible bucket for media and exports (`FILESYSTEM_DISK=s3`) |
| Scheduler | **Exactly one** `scheduler` container (tasks also use `onOneServer()` as a second guard) |
| Queue workers | ≥ 2 `queue` containers: queues `default,notifications,exports` |

## Environment & secrets

Start from `backend/.env.example`. Production values come from the platform's secret store — never from a file in the
repository. Mandatory in production:

- `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY`, `APP_URL` (https)
- `DB_*`, `REDIS_*`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `SESSION_DRIVER=redis`, `SESSION_SECURE_COOKIE=true`
- `REVERB_APP_ID/KEY/SECRET`, `REVERB_HOST`, `REVERB_SCHEME=https`
- `OTP_DEV_ECHO=false` (the app refuses to boot in production if it is true), `SMS_DRIVER=http` + `SMS_HTTP_*`
- `SADAD_*` (see `docs/integrations/SADAD.md`), `FCM_*`, `WHATSAPP_*`, `MAIL_*`

`AppServiceProvider` refuses to boot with `APP_DEBUG=true` in production or `OTP_DEV_ECHO=true` outside local/testing;
the mock courier adapter refuses to run in production.

## Web surfaces served by the image

| Path | What | Built from |
|---|---|---|
| `/` | Customer storefront (React/TypeScript) | `storefront/` → `public/store` |
| `/mobile-web/` | The Flutter customer app for browsers | `mobile/` → `public/mobile-web` |
| `/admin` | Staff dashboard (Livewire) | `backend/` |
| `/api/v1` | REST API | `backend/` |

`docker/php/Dockerfile` builds all of it (`storefront` and `mobileweb` stages), so a deploy needs no manual asset step.
Customer sign-in is by phone OTP: configure `SMS_DRIVER=http` before launch or customers cannot register.

## Pipeline

1. **CI** (`.github/workflows/ci.yml`, every push/PR): Pint, Larastan, `composer audit`, `npm audit`, migrations
   up → down → up on a fresh PostgreSQL, Pest `Unit`, `Feature`, `Concurrency`; Flutter analyze + test; Docker build.
2. **Release** (`.github/workflows/deploy.yml`): every push to `main` deploys to **staging**; **production** is a manual
   dispatch gated by required reviewers on the `production` GitHub environment. The job builds and pushes the image
   tagged with the commit SHA, then runs `ops/deploy.sh <sha>` on the target host over SSH.
3. **`ops/deploy.sh <tag>`**: pull image → verified pre-deploy backup (`ops/backup.sh`) → `migrate --force` once →
   `up -d` → `optimize` → `queue:restart` → health check (`/api/v1/health` must return `"status":"ok"`) → records
   `.last-good-release`.

## Rollout notes for recent releases

- **Cash drawer** adds migration `2026_01_01_001100_create_cash_drawer_tables` (additive) and a new permission grant: re-run
  `php artisan db:seed --class=RolesAndPermissionsSeeder --force` after deploying so branch managers receive `payments.edit`
  (the seeder only adds grants, it never revokes custom ones). Accountants and admins already have it. Custom roles that should
  receive or bank cash need `payments.edit` added in Organization › Roles.
- **Delivery slots**: a branch that publishes delivery slots makes a slot mandatory for single-branch delivery orders. Configure slots
  (Branches › Slots) *before* announcing the feature; branches without slots keep working exactly as before. Mobile builds older than
  this release cannot choose a slot, so they cannot place delivery orders for slot-enabled branches — publish the app update first.

## Catalogue and pictures (household catalogue)

```bash
docker compose run --rm app php artisan db:seed --class=MarketCatalogSeeder --force      # branch, zones, 11 categories, 60 brands, 734 products, stock (no accounts)
docker compose run --rm app php artisan catalog:import-images --delay=250                 # pictures from database/data/market_images.json (re-runnable)
docker compose run --rm app php artisan catalog:category-art                              # Qatari-style cover per category (database/data/category_art)
docker compose run --rm app php artisan catalog:rebrand                                   # rename the source store to Al Bahar (idempotent)
```

- `MarketCatalogSeeder` creates **one** branch, *Al Markhiya Main Branch*, and serves every delivery zone from it. Complete its phone,
  coordinates and opening hours in **Branches** before launch; delivery fees on the zones are placeholders.
- `catalog:import-images` downloads each URL through `MediaService` (type and size checked, re-encoded to WebP, three thumbnail widths) and skips
  products that already have pictures. Files are written to `storage/app/public` (the `storage` volume), served by nginx at `/storage/`
  (`public/storage` link in the image; the web container mounts the same volume read-only).
- The sample showrooms from `DemoCatalogSeeder`/`DemoSeeder` are for local testing only.

## Releasing to the live server (SixPanel) — `scripts/deploy-live.sh`

On the server, as root, with the copy of the script from the commit you release:

```bash
cd /var/www/_sites/albahar-app/compose
git -C src fetch origin claude/optimistic-euler-cffll1
git -C src show <commit>:scripts/deploy-live.sh > /root/deploy-live.sh
bash /root/deploy-live.sh --check <commit>                                        # optional: every check, changes nothing
systemd-run --unit=albahar-deploy --collect bash /root/deploy-live.sh <commit>    # keeps going if SSH drops
journalctl -fu albahar-deploy                                                     # follow it
```

**It builds one stage at a time.** On 27 Dec 2026 building everything at once (Flutter web, web store, admin assets and the PHP
image in parallel) needed more memory than the 8 GB server has, and the server rebooted. Step by step, the same release peaked at
about 4.6 GB of memory + swap and took about 17 minutes. For the same reason, avoid the panel's **Start** for a release: with nothing
cached it builds everything at once.

What the script does (details in its header):

1. **Checks first, changing nothing.** No other release running; the commit is on the branch (so CI checked it); at least
   5.5 GB of free memory + swap (`MIN_START_MB`) and 6 GB of free disk; a valid compose file; and the server's own edits still apply.
2. **Keeps the server's own edits.** Edits made on the server to tracked files in `src/` are carried over to the new commit. If they
   no longer apply, it stops before changing anything. A copy of them is kept with the log. Prefer a setting to a server edit: the
   auction schedule, once a server edit, is now chosen in Settings > Auctions.
3. **Builds with a memory watchdog.** Each Dockerfile stage, then each service image, one at a time. The build stops if free memory
   + swap drops under 1 GB, or if free memory stays under 250 MB for 30 s. If a build fails or is stopped, `src/` goes back to the
   running commit and the live site is not touched. Finished stages stay cached, so a retry is quick.
4. **Backs up the database** to `/var/backups/albahar/pre-<commit>-<time>.sql.gz` (readable by root only).
5. **Switches** the containers (`up -d --no-build`; the `init` service runs the migrations), reloads nginx, waits for
   `/api/v1/health` to answer 200 and checks that the app reports the new version.

Logs, the full build output and a memory trace go to `/var/log/albahar-deploy/<time>-<commit>/`. To roll back, run the script with
the previous commit; its stages are cached. Restore the database backup only if a migration of the bad release must be undone.

The version appears in the dashboard footer on every page: **Version 1.0.<commits> · <short commit> · Updated <Qatar date and time>**.
It comes from `bootstrap/build.json`, baked into the image from the build arguments `APP_VERSION`, `APP_COMMIT` and `APP_BUILT_AT`.
The server's `compose.yaml` must pass them (`x-build: args:` with `${APP_VERSION:-dev}` etc., as in the repository's
`docker-compose.yml`). The script sets them for its own build. Afterwards it reminds you to update the same three values in the
app's SixPanel environment, so that a later Start from the panel labels the images correctly. After a release, ask Cloudflare to
empty its cache for the site if a static file such as `robots.txt` changed (SixPanel → Cloudflare → purge).

## Migrations policy

- Migrations must be backward compatible with the previous release (expand → deploy → contract in a later release).
- Destructive changes (drop/rename) ship only after the code that stops using the column has been live one release.
- Every migration has a working `down()`; CI proves up/down/up.

## Rollback

```bash
./ops/deploy.sh "$(cat .last-good-release)"
```

If the failed release ran a non-reversible migration, restore the pre-deploy backup first
(`docs/operations/BACKUP_RESTORE.md`). Payments and webhooks are idempotent, so SADAD/courier callbacks received during the
rollback window are safely re-applied by `payments:reconcile-pending`.

## Scheduled tasks (run by the `scheduler` container)

| Command | Frequency | Purpose |
|---|---|---|
| `orders:expire-unpaid` | every minute | expire SADAD payments past the 30-min window, cancel order, release stock |
| `inventory:expire-reservations` | every minute | release expired stock reservations exactly once |
| `payments:reconcile-pending` | every 5 min | re-check pending payments via status API, flag missed callbacks |
| `auctions:tick` | as chosen in Settings > Auctions: automatic (default: every 5 s, only when a lot or winner is due), every 5 s, every minute, every 15 minutes or hourly at :37 | open/close lots on server time, settle winners, apply unpaid-winner policy |
| `marketing:send-scheduled` | every minute | dispatch scheduled campaigns |
| `journeys:tick` | every minute | customer journeys, including the automatic abandoned-cart reminders (Sales › Abandoned orders; ships off) |
| `loyalty:expire-points` | daily 02:15 Qatar | expire loyalty points FIFO |

## First production install

```bash
docker compose run --rm app php artisan migrate --force
docker compose run --rm app php artisan db:seed --class=RolesAndPermissionsSeeder --force
docker compose run --rm app php artisan db:seed --class=ReferenceDataSeeder --force
docker compose run --rm app php artisan platform:create-admin
```

Never run `DemoSeeder` in production (it refuses to). Then create branches, hours, zones and staff from the admin.
