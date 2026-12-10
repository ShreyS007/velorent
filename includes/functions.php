<?php
/**
 * VeloRent Shared Helper Functions & Base URL Configuration
 *
 * Provides safe HTML escaping, INR formatting, single-source BASE_URL resolution
 * across root, customer/, and admin/ directories, and inline SVG icon helpers.
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Kolkata');

if (!defined('BASE_URL')) {
    $appRoot = str_replace('\\', '/', (string) realpath(__DIR__ . '/..'));
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT'])) : '';

    $computedBase = '';
    if ($docRoot !== '' && $appRoot !== '' && stripos($appRoot, $docRoot) === 0) {
        $computedBase = rtrim(substr($appRoot, strlen($docRoot)), '/');
    } else {
        // Fallback when served via alias or CLI: infer from script depth
        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if (preg_match('#^(.*?)/(customer|admin|api)/[^/]+$#', $scriptName, $m)) {
            $computedBase = $m[1];
        } elseif (preg_match('#^(.*?)/[^/]+$#', $scriptName, $m)) {
            $computedBase = $m[1];
        }
    }

    define('BASE_URL', $computedBase);
}

/**
 * Build an application-relative URL from BASE_URL.
 */
function vr_url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    if ($clean === '') {
        return BASE_URL === '' ? '/' : BASE_URL . '/';
    }
    return (BASE_URL === '' ? '' : BASE_URL) . '/' . $clean;
}

/**
 * Build an asset URL.
 */
function vr_asset(string $path): string
{
    return vr_url('assets/' . ltrim($path, '/'));
}

/**
 * Resolve a vehicle image path, upgrading legacy placeholder .svg paths to .jpg when available on disk.
 */
function vr_vehicle_image_url(?string $imagePath): string
{
    $clean = trim((string) ($imagePath ?? ''));
    if ($clean === '') {
        $clean = 'assets/images/vehicles/default-vehicle.jpg';
    }

    if (str_ends_with(strtolower($clean), '.svg')) {
        $jpgCandidate = substr($clean, 0, -4) . '.jpg';
        $diskPath = __DIR__ . '/../' . ltrim($jpgCandidate, '/');
        if (is_file($diskPath)) {
            $clean = $jpgCandidate;
        }
    }

    return vr_url($clean);
}

/**
 * Escape dynamic output safely for HTML contexts.
 */
function vr_e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Redirect cleanly to an application path and terminate execution.
 */
function vr_redirect(string $path): never
{
    header('Location: ' . vr_url($path));
    exit;
}

/**
 * Validate and normalize an internal relative redirect path (prevents open redirects).
 * Returns a path relative to the app root (e.g. 'customer/vehicle-details.php?id=1') or null.
 */
function vr_sanitize_internal_redirect(?string $target): ?string
{
    if (!is_string($target)) {
        return null;
    }

    $target = trim($target);
    if ($target === '' || preg_match('/[\r\n\0\\\\]/', $target)) {
        return null;
    }

    // Disallow scheme-relative URLs, external URLs, or protocol prefixes
    if (preg_match('#^(?:[a-z][a-z0-9+.-]*:|//)#i', $target)) {
        return null;
    }

    $parts = parse_url($target);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
        return null;
    }

    $path = (string) ($parts['path'] ?? '');
    if ($path === '') {
        return null;
    }

    // Strip leading BASE_URL or leading slash to obtain app-relative path
    $base = defined('BASE_URL') ? BASE_URL : '';
    if ($base !== '' && stripos($path, $base . '/') === 0) {
        $path = substr($path, strlen($base) + 1);
    } else {
        $path = ltrim($path, '/');
    }

    // Prevent directory traversal
    if ($path === '' || strpos($path, '..') !== false) {
        return null;
    }

    $query = isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';
    return $path . $query;
}

/**
 * Log internal server/database exceptions safely without exposing details to users.
 */
function vr_log_error(string $context, Throwable $e): void
{
    $logDir = __DIR__ . '/../storage/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }

    $entry = sprintf(
        "[%s] [%s] %s in %s:%d\n",
        date('Y-m-d H:i:s'),
        $context,
        $e->getMessage(),
        basename($e->getFile()),
        $e->getLine()
    );

    if (is_dir($logDir) && is_writable($logDir)) {
        @file_put_contents($logDir . '/app.log', $entry, FILE_APPEND | LOCK_EX);
    } else {
        error_log($entry);
    }
}

/**
 * Format currency in Indian Rupees (₹).
 */
function vr_format_inr(float|int|string $amount): string
{
    $num = (float) $amount;
    $formatted = number_format($num, 0, '.', ',');
    return '₹' . $formatted;
}

/**
 * Return status badge metadata (label and CSS modifier).
 */
function vr_status_meta(string $status): array
{
    return match (strtolower($status)) {
        'available'   => ['label' => 'Available',   'class' => 'badge-available'],
        'maintenance' => ['label' => 'Maintenance', 'class' => 'badge-maintenance'],
        'rented'      => ['label' => 'Rented',      'class' => 'badge-unavailable'],
        'inactive'    => ['label' => 'Unavailable', 'class' => 'badge-unavailable'],
        default       => ['label' => ucfirst($status), 'class' => 'badge-unavailable'],
    };
}

/**
 * Return a clean, monochrome inline SVG icon (Lucide-inspired, zero emoji).
 */
function vr_icon(string $name, int $size = 18, string $class = ''): string
{
    $cls = $class !== '' ? ' class="vr-icon ' . vr_e($class) . '"' : ' class="vr-icon"';
    $attrs = sprintf(
        '<svg%s width="%d" height="%d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">',
        $cls,
        $size,
        $size
    );

    $paths = match ($name) {
        'car' => '<path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/>',
        'bike' => '<circle cx="18.5" cy="17.5" r="3.5"/><circle cx="5.5" cy="17.5" r="3.5"/><circle cx="15" cy="5" r="1"/><path d="M12 17.5V14l-3-3 4-3 2 3h2"/>',
        'scooter' => '<circle cx="6" cy="17" r="3"/><circle cx="18" cy="17" r="3"/><path d="M9 17h6l2-7h-3l-1-4h-3"/><path d="M6 14l1-4h3"/>',
        'map-pin' => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
        'calendar' => '<rect width="18" height="18" x="3" y="4" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'fuel' => '<line x1="3" x2="15" y1="22" y2="22"/><line x1="4" x2="14" y1="9" y2="9"/><path d="M14 22V4a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v18"/><path d="M14 13h2a2 2 0 0 1 2 2v2a2 2 0 0 0 2 2a2 2 0 0 0 2-2V9.83a2 2 0 0 0-.59-1.42L18 5"/>',
        'settings' => '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'shield' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
        'check-circle' => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'arrow-right' => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'arrow-left' => '<path d="m12 19-7-7 7-7"/><path d="M19 12H5"/>',
        'eye' => '<path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/>',
        'eye-off' => '<path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49"/><path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/><path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143"/><path d="m2 2 20 20"/>',
        'menu' => '<line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="18" y2="18"/>',
        'x' => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'phone' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'mail' => '<rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
        'lock' => '<rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'info' => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
        'sliders' => '<line x1="4" x2="4" y1="21" y2="14"/><line x1="4" x2="4" y1="10" y2="3"/><line x1="12" x2="12" y1="21" y2="12"/><line x1="12" x2="12" y1="8" y2="3"/><line x1="20" x2="20" y1="21" y2="16"/><line x1="20" x2="20" y1="12" y2="3"/><line x1="2" x2="6" y1="14" y2="14"/><line x1="10" x2="14" y1="8" y2="8"/><line x1="18" x2="22" y1="16" y2="16"/>',
        'tag' => '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/>',
        'globe' => '<circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/>',
        'linkedin' => '<path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-2-2 2 2 0 0 0-2 2v7h-4v-7a6 6 0 0 1 6-6z"/><rect width="4" height="12" x="2" y="9"/><circle cx="4" cy="4" r="2"/>',
        'instagram' => '<rect width="20" height="20" x="2" y="2" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" x2="17.51" y1="6.5" y2="6.5"/>',
        default => '<circle cx="12" cy="12" r="9"/>',
    };

    return $attrs . $paths . '</svg>';
}
