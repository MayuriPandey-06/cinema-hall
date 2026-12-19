#!/usr/bin/env bash
set -euo pipefail

# Configure Apache to listen on $PORT (used by Railway, Render, Fly.io)
PORT="${PORT:-80}"
sed -i "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/:80/:${PORT}/" /etc/apache2/sites-available/000-default.conf

# Auto-import database.sql on first boot if DB env vars are present and tables don't exist
DB_HOST="${CINEMA_DB_HOST:-${MYSQLHOST:-}}"
DB_PORT="${CINEMA_DB_PORT:-${MYSQLPORT:-3306}}"
DB_NAME="${CINEMA_DB_NAME:-${MYSQLDATABASE:-}}"
DB_USER="${CINEMA_DB_USER:-${MYSQLUSER:-}}"
DB_PASS="${CINEMA_DB_PASS:-${MYSQLPASSWORD:-}}"

if [ -n "$DB_HOST" ] && [ -n "$DB_NAME" ] && [ -n "$DB_USER" ]; then
    echo "Checking database '${DB_NAME}' on ${DB_HOST}:${DB_PORT}..."
    HAS_USERS=$(mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" ${DB_PASS:+-p"$DB_PASS"} \
        -N -s -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${DB_NAME}' AND table_name='users';" 2>/dev/null || echo "err")
    if [ "$HAS_USERS" = "0" ]; then
        echo "Initializing schema and seed data from database.sql..."
        sed '/^CREATE DATABASE /d;/^  CHARACTER SET /d;/^  COLLATE /d;/^USE `cinema`;/d' /var/www/html/database.sql \
            | mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" ${DB_PASS:+-p"$DB_PASS"} "$DB_NAME"
        echo "Database initialized."
    fi
fi

exec apache2-foreground
