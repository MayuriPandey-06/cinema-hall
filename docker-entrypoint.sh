#!/usr/bin/env bash
set -euo pipefail

# Configure Apache to listen on $PORT (used by Railway, Render, Fly.io)
PORT="${PORT:-80}"
sed -i "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/:80/:${PORT}/" /etc/apache2/sites-available/000-default.conf

if [ -n "${RAILWAY_PROJECT_ID:-}" ] && [ -z "${CINEMA_ADMIN_PASSWORD:-}" ]; then
    echo "CINEMA_ADMIN_PASSWORD must be set on Railway before starting the public app."
    exit 1
fi

# Auto-import database.sql on first boot if DB env vars are present and tables don't exist
DB_HOST="${CINEMA_DB_HOST:-${MYSQLHOST:-}}"
DB_PORT="${CINEMA_DB_PORT:-${MYSQLPORT:-3306}}"
DB_NAME="${CINEMA_DB_NAME:-${MYSQLDATABASE:-}}"
DB_USER="${CINEMA_DB_USER:-${MYSQLUSER:-}}"
DB_PASS="${CINEMA_DB_PASS:-${MYSQLPASSWORD:-}}"

mysql_command() {
    if [ -n "$DB_PASS" ]; then
        MYSQL_PWD="$DB_PASS" mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" "$@"
    else
        mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" "$@"
    fi
}

if [ -n "$DB_HOST" ] && [ -n "$DB_NAME" ] && [ -n "$DB_USER" ]; then
    echo "Checking database '${DB_NAME}' on ${DB_HOST}:${DB_PORT}..."
    if ! HAS_USERS=$(mysql_command -N -s -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${DB_NAME}' AND table_name='users';"); then
        echo "Failed to check whether the database schema is initialized." >&2
        exit 1
    fi
    if [ "$HAS_USERS" = "0" ]; then
        echo "Initializing schema and seed data from database.sql..."
        sed '/^CREATE DATABASE /d;/^  CHARACTER SET /d;/^  COLLATE /d;/^USE `cinema`;/d' /var/www/html/database.sql \
            | mysql_command "$DB_NAME"
        echo "Database initialized."
    fi
fi

if [ -n "${CINEMA_ADMIN_PASSWORD:-}" ]; then
    php -r '
        $password = getenv("CINEMA_ADMIN_PASSWORD");
        if (!is_string($password) || strlen($password) < 12) {
            fwrite(STDERR, "CINEMA_ADMIN_PASSWORD must be at least 12 characters.\n");
            exit(1);
        }

        $env = static function (string $name, string $fallback): string {
            $value = getenv($name);
            return is_string($value) && $value !== "" ? $value : $fallback;
        };
        $host = $env("CINEMA_DB_HOST", $env("MYSQLHOST", "127.0.0.1"));
        $port = $env("CINEMA_DB_PORT", $env("MYSQLPORT", "3306"));
        $name = $env("CINEMA_DB_NAME", $env("MYSQLDATABASE", "cinema"));
        $user = $env("CINEMA_DB_USER", $env("MYSQLUSER", "root"));
        $pass = $env("CINEMA_DB_PASS", $env("MYSQLPASSWORD", ""));

        try {
            $pdo = new PDO(
                "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
                $user,
                $pass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
            $stmt = $pdo->prepare(
                "UPDATE users SET password_hash = ? WHERE email = ? AND role = ?"
            );
            $stmt->execute([
                password_hash($password, PASSWORD_DEFAULT),
                "admin@cinema.test",
                "admin",
            ]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException("Seed admin account was not found.");
            }
        } catch (Throwable $error) {
            fwrite(STDERR, "Could not secure the seeded admin account: " . $error->getMessage() . "\n");
            exit(1);
        }
    '
    echo "Seeded admin account secured."
fi

exec apache2-foreground
