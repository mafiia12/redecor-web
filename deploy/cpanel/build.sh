#!/usr/bin/env bash
# Builds one ready-to-upload cPanel package for one Laravel system. Run it on a development machine, never on the host.
#
#   deploy/cpanel/build.sh redecor-web laravel [--content <folder>] [--overlay <folder>] [--pr <number>] [--out <folder>]
#
# First argument: a file in installer/systems. Second: the Laravel folder. The package holds the code, the vendor
# folder, the built assets, the Arabic installer and the guide. It never holds .env, tests, logs or uploads.
# --overlay copies ready-built files (a separate frontend, .htaccess) over public/.
set -euo pipefail

HERE="$(cd "$(dirname "$0")" && pwd)"
SYSTEM="${1:?system name}"; SOURCE="$(cd "${2:?Laravel folder}" && pwd)"; shift 2
CONTENT=""; OVERLAY=""; PR=""; OUT="$PWD/release"; GUIDE="${GUIDE:-$HERE/ENGINEER-GUIDE-AR.md}"; CONFIG="${CONFIG:-$HERE/installer/systems/$SYSTEM.php}"
while [ $# -gt 0 ]; do case "$1" in --content) CONTENT="$(cd "$2" && pwd)"; shift 2;; --overlay) OVERLAY="$(cd "$2" && pwd)"; shift 2;; --pr) PR="$2"; shift 2;; --out) mkdir -p "$2"; OUT="$(cd "$2" && pwd)"; shift 2;; *) echo "Unknown option $1" >&2; exit 1;; esac; done

if [ -n "$(git -C "$SOURCE" status --porcelain -- "$SOURCE" "$HERE" 2>/dev/null)" ] && [ "${ALLOW_DIRTY:-0}" != 1 ]; then
    echo "There are changes that are not committed, so the package could not be traced to a commit." >&2; exit 1
fi
COMMIT="${COMMIT:-$(git -C "$SOURCE" rev-parse HEAD)}"; DATE="$(date +%Y%m%d)"; NAME="$SYSTEM-$DATE"
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
APP="$STAGE/$NAME/$SYSTEM"; mkdir -p "$APP" "$OUT"

rsync -a --exclude=/.env --exclude='/.env.*' --exclude=/tests --exclude=/node_modules --exclude=/content-pack --exclude=/public/media --exclude=/public/storage --exclude=/phpunit.xml \
    --exclude='/.*.cache' --exclude=/.github --exclude=/.editorconfig --exclude=/.styleci.yml --exclude=/.npmrc --exclude=/.gitattributes --exclude='/storage/app/**' --exclude='/storage/logs/*' \
    --exclude='/storage/framework/*/*' --exclude='/bootstrap/cache/*' "$SOURCE/" "$APP/"
cp "$SOURCE/.env.example" "$APP/.env.example"
mkdir -p "$APP"/storage/{app/public,app/private,logs,framework/{cache/data,sessions,views}} "$APP/bootstrap/cache"

( cd "$APP" && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet --no-scripts && php artisan package:discover --ansi >/dev/null \
    && if php artisan list --raw | grep -q '^filament:assets'; then php artisan filament:assets >/dev/null; fi )
rm -f "$APP"/bootstrap/cache/*.php "$APP"/storage/logs/*
find "$APP/vendor" -type d \( -name .git -o -name .github -o -name tests -o -name Tests -o -name docs \) -prune -exec rm -rf {} + 2>/dev/null || true
( cd "$APP" && COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --optimize --no-scripts --quiet && php artisan --version >/dev/null ); rm -f "$APP"/bootstrap/cache/*.php
if [ -n "$CONTENT" ]; then cp -rL "$CONTENT" "$APP/content-pack"; fi
if [ -n "$OVERLAY" ]; then cp -r "$OVERLAY/." "$APP/public/"; fi

# One self-contained installer: the shared code with this system's settings inside it.
php -r '[$t, $core, $conf, $out] = [null, file_get_contents($argv[1]), preg_replace("/^<\?php\s*/", "", file_get_contents($argv[2])), $argv[3]];
    $mark = "\$system = null; /*SYSTEM*/"; if (substr_count($core, $mark) !== 1) { fwrite(STDERR, "marker missing\n"); exit(1); }
    file_put_contents($out, str_replace($mark, "\$system = call_user_func(function () {\n".$conf."});", $core));' "$HERE/installer/installer.php" "$CONFIG" "$APP/public/install.php"
php -l "$APP/public/install.php" >/dev/null

php -r '[, $file, $system, $version, $commit, $pr] = $argv; file_put_contents($file, json_encode(["system" => $system, "version" => $version, "commit" => $commit, "pr" => $pr === "" ? null : (int) $pr, "built_at" => date("c")], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");' "$APP/RELEASE.json" "$SYSTEM" "$DATE" "$COMMIT" "$PR"
cp "$GUIDE" "$STAGE/$NAME/دليل-الرفع.md"
find "$STAGE/$NAME" -type d -exec chmod 755 {} +; find "$STAGE/$NAME" -type f -exec chmod 644 {} +

# A package must never carry secrets or a visitor's files.
if find "$APP" -maxdepth 1 -name '.env' | grep -q . || find "$APP/storage" -type f ! -name .gitignore | grep -q .; then echo "The package holds private files. Stopped." >&2; exit 1; fi

ZIP="$OUT/$NAME.zip"; rm -f "$ZIP"
( cd "$STAGE/$NAME" && zip -qr -X "$ZIP" . )
php -r '[, $zip, $system, $version, $commit, $pr, $files, $out] = $argv;
    $m = ["system" => $system, "version" => $version, "zip" => basename($zip), "bytes" => filesize($zip), "size_mb" => round(filesize($zip) / 1048576, 1), "sha256" => hash_file("sha256", $zip), "files" => (int) $files, "commit" => $commit, "pr" => $pr === "" ? null : (int) $pr];
    file_put_contents($out, json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n"); echo json_encode($m, JSON_UNESCAPED_SLASHES), "\n";' "$ZIP" "$SYSTEM" "$DATE" "$COMMIT" "$PR" "$(find "$STAGE/$NAME" -type f | wc -l)" "$OUT/$NAME.manifest.json"
