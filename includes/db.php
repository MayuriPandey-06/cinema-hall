<?php
/**
 * Core configuration, PDO connection, session bootstrap, and shared helpers.
 * Included by every page in the application.
 */

// ---------------------------------------------------------------------------
// 1. DATABASE & APPLICATION CONFIGURATION
// ---------------------------------------------------------------------------
define('DB_HOST', getenv('CINEMA_DB_HOST') ?: (getenv('MYSQLHOST') ?: '127.0.0.1'));
define('DB_PORT', getenv('CINEMA_DB_PORT') ?: (getenv('MYSQLPORT') ?: '3306'));
define('DB_NAME', getenv('CINEMA_DB_NAME') ?: (getenv('MYSQLDATABASE') ?: 'cinema'));
define('DB_USER', getenv('CINEMA_DB_USER') ?: (getenv('MYSQLUSER') ?: 'root'));
define('DB_PASS', getenv('CINEMA_DB_PASS') !== false ? getenv('CINEMA_DB_PASS') : (getenv('MYSQLPASSWORD') !== false ? getenv('MYSQLPASSWORD') : ''));
define('DB_CHARSET', 'utf8mb4');

define('MAX_SEATS_PER_BOOKING', 8);
define('BOOKING_CUTOFF_MINUTES', 15);
define('SHOW_GAP_MINUTES', 15);
define('LOGIN_MAX_FAILS', 5);
define('LOCK_MINUTES', 10);
define('SESSION_LIFETIME_SECONDS', 60 * 60 * 24 * 30); // 30 days (stay logged in until manual logout)

// ---------------------------------------------------------------------------
// 2. ERROR HANDLING, TIMEZONE & SECURITY HEADERS
// ---------------------------------------------------------------------------
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cinema_php_errors.log');

date_default_timezone_set('Asia/Kolkata');

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
}

// ---------------------------------------------------------------------------
// 3. SESSION INITIALIZATION (Persistent 30-day session until explicit logout)
// ---------------------------------------------------------------------------
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $sessDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cinemagic_sessions';
    if (!is_dir($sessDir)) {
        @mkdir($sessDir, 0700, true);
    }
    if (is_dir($sessDir) && is_writable($sessDir)) {
        session_save_path($sessDir);
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.gc_maxlifetime', (string)SESSION_LIFETIME_SECONDS);
    ini_set('session.cookie_lifetime', (string)SESSION_LIFETIME_SECONDS);

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME_SECONDS,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $isHttps,
    ]);
    session_start();
}

// ---------------------------------------------------------------------------
// 4. PDO CONNECTION SINGLETON
// ---------------------------------------------------------------------------
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '+05:30'");
        return $pdo;
    } catch (Throwable $ex) {
        error_log('[CinePass DB Error] ' . $ex->getMessage());
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "Service temporarily unavailable.\n");
            exit(1);
        }
        http_response_code(503);
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
           . '<meta name="viewport" content="width=device-width, initial-scale=1">'
           . '<title>Service Unavailable - CineMagic</title>'
           . '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;'
           . 'background:#08090D;color:#F7F3ED;font-family:system-ui,sans-serif;padding:24px;}'
           . '.box{max-width:440px;background:#151821;border:1px solid rgba(255,135,61,.3);border-radius:16px;'
           . 'padding:28px;text-align:center;}h1{color:#FF873D;margin-top:0;font-size:1.5rem;}'
           . 'p{color:#A3A7B2;line-height:1.5;}</style></head>'
           . '<body><div class="box"><h1>Service Temporarily Unavailable</h1>'
           . '<p>We are having trouble connecting to our box office right now. Please try again in a moment.</p>'
           . '</div></body></html>';
        exit;
    }
}

// ---------------------------------------------------------------------------
// 5. URL, ESCAPING, CURRENCY & FLASH HELPERS
// ---------------------------------------------------------------------------
function app_base(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if (preg_match('#^(.*?)/(?:admin|api)/[^/]+$#', $script, $m)) {
        $base = $m[1];
    } else {
        $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
        $base = ($dir === '.' || $dir === '') ? '' : $dir;
    }
    return $base;
}

function url(string $path = ''): string
{
    $base = app_base();
    $clean = ltrim($path, '/');
    return ($base === '' ? '' : $base) . '/' . $clean;
}

function e(mixed $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money(float|int|string $n): string
{
    $val = (float)$n;
    $neg = $val < 0;
    $abs = abs($val);
    $formatted = number_format($abs, 2, '.', '');
    [$intPart, $decPart] = explode('.', $formatted);

    if (strlen($intPart) > 3) {
        $last3 = substr($intPart, -3);
        $rest  = substr($intPart, 0, -3);
        $rest  = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $grouped = $rest . ',' . $last3;
    } else {
        $grouped = $intPart;
    }

    return ($neg ? '-' : '') . '₹' . $grouped . '.' . $decPart;
}

function redirect(string $location, int $status = 302): never
{
    header('Location: ' . $location, true, $status);
    exit;
}

function flash(string $msg, string $type = 'info'): void
{
    if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        $_SESSION['flash'] = [];
    }
    $_SESSION['flash'][] = ['msg' => $msg, 'type' => $type];
}

function show_flash(): string
{
    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return '';
    }
    $items = $_SESSION['flash'];
    unset($_SESSION['flash']);

    $html = '<div class="flash-stack" aria-live="polite">';
    foreach ($items as $item) {
        $type = in_array($item['type'] ?? 'info', ['ok', 'warn', 'danger', 'info'], true)
            ? $item['type']
            : 'info';
        $role = ($type === 'danger' || $type === 'warn') ? 'alert' : 'status';
        $html .= '<div class="flash flash-' . e($type) . '" role="' . $role . '">'
               . e($item['msg'] ?? '')
               . '</div>';
    }
    $html .= '</div>';
    return $html;
}

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function audit(string $action, string $details = '', ?int $userIdOverride = null): void
{
    try {
        $uid = $userIdOverride ?? ($_SESSION['user_id'] ?? null);
        $stmt = db()->prepare(
            'INSERT INTO audit_log (user_id, action, details, ip) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            $uid !== null ? (int)$uid : null,
            substr($action, 0, 60),
            $details,
            client_ip(),
        ]);
    } catch (Throwable $ex) {
        error_log('[CinePass Audit Error] ' . $ex->getMessage());
    }
}

// ---------------------------------------------------------------------------
// 6. SHOW TIME & URL SAFETY HELPERS
// ---------------------------------------------------------------------------
function cinema_day(string $datetime): string
{
    $ts = strtotime($datetime);
    if ($ts === false) {
        return date('Y-m-d');
    }
    $hour = (int)date('G', $ts);
    if ($hour < 5) {
        return date('Y-m-d', strtotime('-1 day', $ts));
    }
    return date('Y-m-d', $ts);
}

function format_cinema_day_heading(string $ymd): string
{
    $today = date('Y-m-d');
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    if ($ymd === $today) {
        return 'Today';
    }
    if ($ymd === $tomorrow) {
        return 'Tomorrow';
    }
    $ts = strtotime($ymd);
    return $ts !== false ? date('D j M', $ts) : $ymd;
}

function format_show_time_label(string $datetime): string
{
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }
    $hour = (int)date('G', $ts);
    $time = date('g:i A', $ts);
    if ($hour < 5) {
        return 'Tonight ' . $time;
    }
    return $time;
}

function format_show_datetime(string $datetime): string
{
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }
    $day = cinema_day($datetime);
    $heading = format_cinema_day_heading($day);
    return $heading . ' · ' . format_show_time_label($datetime);
}

function safe_next_url(?string $next, string $default = 'index.php'): string
{
    if (!is_string($next)) {
        return $default;
    }
    $next = trim($next);
    if ($next === '' || strlen($next) > 500) {
        return $default;
    }
    if (preg_match('/[\r\n\0\\\\]/', $next)) {
        return $default;
    }
    if (str_starts_with($next, '//') || str_starts_with($next, '/')) {
        // Allow single leading slash internal paths only if within app, otherwise strip/validate
        if (str_starts_with($next, '//')) {
            return $default;
        }
    }
    $parts = parse_url($next);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
        return $default;
    }
    return $next;
}

function poster_src(?string $url): string
{
    $u = trim((string)$url);
    if ($u !== '' && preg_match('#^https?://#i', $u)) {
        return $u;
    }
    if ($u !== '' && preg_match('#^assets/img/[a-zA-Z0-9._/-]+$#', $u) && !str_contains($u, '..')) {
        return url($u);
    }
    return url('assets/img/poster-fallback.svg');
}

/**
 * Computes seat category and price for a 0-based row index inside a screen.
 * Front rows (0..1): Classic (basePrice)
 * Middle rows (2..totalRows-3): Prime (basePrice + 60)
 * Back 2 rows (totalRows-2..totalRows-1): Recliner VIP (basePrice + 140)
 */
function seat_tier_for_row(int $rowIndex, int $totalRows, float $basePrice): array
{
    if ($totalRows <= 3) {
        return ['key' => 'classic', 'label' => 'Classic', 'price' => round($basePrice, 2)];
    }
    if ($rowIndex >= ($totalRows - 2)) {
        return ['key' => 'recliner', 'label' => 'Recliner VIP', 'price' => round($basePrice + 140.0, 2)];
    }
    if ($rowIndex >= 2) {
        return ['key' => 'prime', 'label' => 'Prime', 'price' => round($basePrice + 60.0, 2)];
    }
    return ['key' => 'classic', 'label' => 'Classic', 'price' => round($basePrice, 2)];
}

/**
 * Converts a YouTube watch/short/embed URL to a safe embed URL, or returns null.
 */
function youtube_embed_url(?string $rawUrl): ?string
{
    $u = trim((string)$rawUrl);
    if ($u === '') {
        return null;
    }
    if (preg_match('#(?:youtube\.com/watch\?v=|youtu\.be/|youtube\.com/embed/)([A-Za-z0-9_-]{11})#', $u, $m)) {
        return 'https://www.youtube.com/embed/' . $m[1] . '?autoplay=1&rel=0';
    }
    return null;
}

/**
 * Returns the creative CineMagic inline SVG brand icon.
 */
function cinemagic_icon_svg(int $size = 32): string
{
    static $uid = 0;
    $uid++;
    $g = 'cmg' . $uid;
    return '<svg class="brand-svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="' . $size . '" height="' . $size . '" aria-hidden="true">'
         . '<defs><linearGradient id="' . $g . '" x1="0" y1="0" x2="1" y2="1">'
         . '<stop offset="0%" stop-color="#FF3038"/><stop offset="30%" stop-color="#FF5938"/>'
         . '<stop offset="58%" stop-color="#FF873D"/><stop offset="82%" stop-color="#FFB342"/>'
         . '<stop offset="100%" stop-color="#FFE16A"/></linearGradient></defs>'
         . '<rect width="64" height="64" rx="16" fill="#0D1018"/>'
         . '<rect x="2.5" y="2.5" width="59" height="59" rx="13.5" fill="none" stroke="url(#' . $g . ')" stroke-width="2.4" stroke-opacity="0.75"/>'
         . '<circle cx="32" cy="34" r="19" fill="none" stroke="url(#' . $g . ')" stroke-width="2.6" stroke-dasharray="10 4.5" stroke-linecap="round"/>'
         . '<circle cx="32" cy="19" r="2.2" fill="#FFE16A"/><circle cx="18" cy="34" r="2.2" fill="#FF5938"/>'
         . '<circle cx="46" cy="34" r="2.2" fill="#FFB342"/><circle cx="32" cy="49" r="2.2" fill="#FF873D"/>'
         . '<path d="M32 22 L34.8 30.8 L43.5 34 L34.8 37.2 L32 46 L29.2 37.2 L20.5 34 L29.2 30.8 Z" fill="url(#' . $g . ')"/>'
         . '<polygon points="30.5,30.5 36.2,34 30.5,37.5" fill="#08090D"/>'
         . '<path d="M51 9 L52.3 12.7 L56 14 L52.3 15.3 L51 19 L49.7 15.3 L46 14 L49.7 12.7 Z" fill="#FFE16A"/>'
         . '</svg>';
}

function render_error_page(int $code, string $title, string $message, bool $isAdmin = false): never
{
    http_response_code($code);
    $pageTitle = $title . ' - CineMagic';
    require __DIR__ . '/header.php';
    echo '<section class="empty-state error-state">'
       . '<div class="error-code">' . (int)$code . '</div>'
       . '<h1>' . e($title) . '</h1>'
       . '<p class="muted">' . e($message) . '</p>'
       . '<div class="actions-row">'
       . '<a class="btn btn-primary" href="' . e(url($isAdmin ? 'admin/index.php' : 'index.php')) . '">Go Home</a>'
       . '</div></section>';
    require __DIR__ . '/footer.php';
    exit;
}
