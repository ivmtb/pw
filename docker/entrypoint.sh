#!/bin/sh
# ProcessWire container entrypoint
#
# 1. Seeds the persistent site/assets volume with the files baked into the image
# 2. Waits for the database
# 3. Imports docker/seed/*.sql(.gz) when the database is empty
# 4. Runs RockMigrations (set RUN_MIGRATIONS=false to skip)
# 5. Starts Apache
set -e

WEB_ROOT=/var/www/html
ASSETS="$WEB_ROOT/site/assets"
ASSETS_SEED=/opt/pw/assets-seed
DB_SEED_DIR=/opt/pw/seed

log() { echo "[entrypoint] $*"; }

# --- 1. Assets volume -----------------------------------------------------------------
# Copy files that are missing in the volume, never overwrite what is there.
mkdir -p "$ASSETS"
if [ -d "$ASSETS_SEED" ]; then
	cp -an "$ASSETS_SEED/." "$ASSETS/"
fi
mkdir -p "$ASSETS/cache" "$ASSETS/logs" "$ASSETS/sessions" "$ASSETS/files" "$ASSETS/backups"
# FileCompiler output is rebuilt on demand; clear it so a new deploy never runs stale code.
rm -rf "$ASSETS/cache/FileCompiler"
chown -R www-data:www-data "$ASSETS"

# --- 2. Wait for the database ---------------------------------------------------------
: "${DB_HOST:=db}"
: "${DB_PORT:=3306}"
export DB_HOST DB_PORT

db_query() {
	php -r '
		try {
			$pdo = new PDO(
				"mysql:host=" . getenv("DB_HOST") . ";port=" . getenv("DB_PORT") . ";dbname=" . getenv("DB_NAME"),
				getenv("DB_USER"), getenv("DB_PASS"), [PDO::ATTR_TIMEOUT => 3]
			);
			echo (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn();
		} catch(Throwable $e) { fwrite(STDERR, $e->getMessage() . "\n"); exit(1); }
	'
}

log "Waiting for database $DB_HOST:$DB_PORT ..."
tries=0
until TABLES=$(db_query 2>/tmp/db_error); do
	tries=$((tries + 1))
	if [ "$tries" -ge 60 ]; then
		log "Database not reachable after 120s: $(cat /tmp/db_error)"
		exit 1
	fi
	sleep 2
done
log "Database is up ($TABLES tables)."

# --- 3. Import seed into an empty database --------------------------------------------
if [ "$TABLES" = "0" ]; then
	SEED=$(find "$DB_SEED_DIR" -maxdepth 1 -type f \( -name '*.sql' -o -name '*.sql.gz' \) 2>/dev/null | sort | head -n 1)
	if [ -n "$SEED" ]; then
		log "Empty database, importing $(basename "$SEED") ..."
		case "$SEED" in
			*.gz) READ="gunzip -c" ;;
			*) READ="cat" ;;
		esac
		$READ "$SEED" | MYSQL_PWD="$DB_PASS" mariadb --skip-ssl-verify-server-cert \
			-h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" "$DB_NAME"
		log "Import done."
	else
		log "WARNING: database is empty and no seed found in docker/seed/. ProcessWire will not run until a database is imported."
	fi
fi

# --- 4. Migrations --------------------------------------------------------------------
if [ "${RUN_MIGRATIONS:-true}" = "true" ] && [ -f "$WEB_ROOT/site/modules/RockMigrations/migrate.php" ]; then
	log "Running RockMigrations ..."
	if ! runuser -u www-data -- php "$WEB_ROOT/site/modules/RockMigrations/migrate.php"; then
		log "WARNING: migrations failed, starting anyway. Check the output above."
	fi
fi

# --- 5. Start -------------------------------------------------------------------------
exec "$@"
