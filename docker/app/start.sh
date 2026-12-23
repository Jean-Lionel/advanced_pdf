#!/usr/bin/env bash
# Starts MariaDB, prepares the app on first run, then runs API + queue + Vite.
set -e

# FRONTEND_MODE=build (default): npm install + npm run build, then serve the build (vite preview).
# FRONTEND_MODE=dev: Vite dev server with hot reload.
FRONTEND_MODE="${FRONTEND_MODE:-build}"

# 1. Database
if [ ! -d /var/lib/mysql/mysql ]; then
  mariadb-install-db --user=mysql --datadir=/var/lib/mysql >/dev/null
fi
mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld
mysqld_safe --user=mysql --bind-address=127.0.0.1 >/dev/null 2>&1 &
until mariadb-admin ping --silent; do sleep 1; done
mariadb <<SQL
CREATE DATABASE IF NOT EXISTS advanced_pdf CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS advanced_pdf_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'advanced_pdf'@'localhost' IDENTIFIED BY 'advanced_pdf';
CREATE USER IF NOT EXISTS 'advanced_pdf'@'127.0.0.1' IDENTIFIED BY 'advanced_pdf';
GRANT ALL PRIVILEGES ON advanced_pdf.* TO 'advanced_pdf'@'localhost', 'advanced_pdf'@'127.0.0.1';
GRANT ALL PRIVILEGES ON advanced_pdf_test.* TO 'advanced_pdf'@'localhost', 'advanced_pdf'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL

# 2. Backend
cd /app/backend
[ -f .env ] || cp .env.example .env
# artisan serve does not pass container env vars on, so write them into .env.
for key in DB_HOST DB_PORT FRONTEND_URL SANCTUM_STATEFUL_DOMAINS; do
  val="${!key}"
  [ -n "$val" ] && sed -i "s#^$key=.*#$key=$val#" .env
done
composer install --no-interaction
grep -q '^APP_KEY=base64' .env || php artisan key:generate --force
if [ ! -f /var/lib/mysql/.seeded ]; then
  php artisan migrate --force --seed && touch /var/lib/mysql/.seeded
else
  php artisan migrate --force
fi

# 3. Frontend: reinstall dependencies and rebuild on every start so code changes are applied.
cd /app/frontend
npm install
if [ "$FRONTEND_MODE" != "dev" ]; then
  npm run build
fi

# 4. Run everything (stops all if one dies)
cd /app/backend
php artisan serve --host=127.0.0.1 --port=8000 &
php artisan queue:listen --tries=1 --timeout=0 &
# Scheduled clean-up, including the files of visitors without an account.
php artisan schedule:work >/dev/null &
if [ "$FRONTEND_MODE" = "dev" ]; then
  (cd /app/frontend && npm run dev -- --host 0.0.0.0) &
else
  (cd /app/frontend && npm run preview -- --host 0.0.0.0) &
fi
wait -n
exit $?
