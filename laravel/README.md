# RE DECOR & MORE website, Laravel version

Public site in English (`/`) and Arabic (`/ar`), and an Arabic staff panel (`/admin`).
PHP 8.3+, MySQL 8 or MariaDB 10.6+, Laravel 13, Filament 5. The server needs no Node, Python or Docker.
The design is Blade, one hand-written stylesheet and one small script, so there is no build step to break.

This folder and `deploy/cpanel` are the whole system. Nothing in them reads, builds or runs the previous website
(`frontend`, `backend`, `tools`), and CI deletes those folders before it tests and packages this one.

## Run it locally

```bash
cd laravel
composer install
cp .env.example .env            # fill in an empty database and its user
php artisan key:generate
php artisan migrate --seed      # tables, the four services, the four project groups, office, redirects
php artisan filament:assets     # the panel's own CSS and JS (generated, not committed)
php artisan storage:link        # public/media, so photos are served straight from disk
php artisan redecor:create-admin you@example.com --name="Your name"
php artisan serve
```

Photos and logos are not in this repository because it is public. With the content pack at hand:

```bash
php artisan redecor:import-content /path/to/content-pack
```

Everything it adds is unpublished. A project appears on the site after someone records the client's approval in
the panel and publishes it. A client logo needs its own approval. To look before approving, use
"معاينة الموقع" in the panel or issue a preview link.

## Tests

```bash
php artisan test                # needs an empty MySQL or MariaDB database called redecor_test
node tests/browser/run.js       # opens a running copy in Chromium: see the notes at the top of the file
```

## Where things are

| Path | What |
| --- | --- |
| `app/Support`, `app/Services` | Rules that both the site and the panel use: visibility, approvals, photos, enquiries, imports, backups |
| `app/Filament` | The staff panel |
| `resources/views/site`, `public/css/site.css`, `public/js/site.js` | The public pages |
| `lang/{ar,en}/site.php` | Every sentence on the site. Staff can change them in the panel without touching these files |
| `config/redecor.php` | Lists, limits and defaults |
| `routes/console.php` | Everything the one cron line runs |
| `../deploy/cpanel` | The installer, the build script and the guide for the hosting engineer |

## Excel files

Everything that reads or writes Excel here uses PhpSpreadsheet. Filament also asks for `openspout/openspout`, only for its own
export button, which this panel doesn't use. `replace` in `composer.json` keeps that package out, because the version Filament
allows has a known flaw and no fix (GHSA-84qc-g7hh-cwgg). To use Filament's Excel export one day, first check that it accepts a
fixed version, then remove the `replace` entry.

## Build the cPanel package

```bash
deploy/cpanel/build.sh redecor-web laravel --content /path/to/content-pack --pr 2 --out release
```

It refuses to run with uncommitted changes, so each ZIP traces back to a commit. Next to the ZIP it writes a manifest
with the size and SHA-256. The steps on the host are in [`ENGINEER-GUIDE-AR.md`](../deploy/cpanel/ENGINEER-GUIDE-AR.md).
Another Laravel system can use the same script: give it a file like `installer/systems/redecor-web.php`.

## Commands

| Command | What it does |
| --- | --- |
| `redecor:create-admin {email}` | Creates an administrator or gives one a new password |
| `redecor:import-content {folder}` | Loads the content pack as drafts. Safe to repeat |
| `redecor:import-projects {file}` | Checks an Excel, CSV or JSON file. `--apply` creates the drafts |
| `redecor:import-photos {folder or zip}` | Checks photos named `slug__01__render.jpg`. `--apply` adds them |
| `redecor:import-legacy {database}` | Reports what would come over from the previous version's SQLite file. Add `--apply` to import it |
| `redecor:backup` / `redecor:restore {file}` | Database backup (`--full` adds photos and attachments), and putting one back |
