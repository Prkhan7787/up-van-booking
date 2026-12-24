<?php
declare(strict_types=1);
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** MySQL connections expose TIMESTAMP values in UTC; display them in the project timezone. */
function format_system_timestamp(?string $utcTimestamp): string
{
    if ($utcTimestamp === null || $utcTimestamp === '') return '—';
    $utc = new DateTimeZone('UTC');
    $local = new DateTimeZone('Asia/Bangkok');
    $value = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $utcTimestamp, $utc);
    $errors = DateTimeImmutable::getLastErrors();
    if ($value === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) return '—';
    return $value->setTimezone($local)->format('d/m/Y H:i');
}

/** Public path prefix of this installation: '' at localhost root, '/car_booking' under IIS virtual directory. */
function app_base(): string
{
    static $base = null;
    if ($base !== null) return $base;
    $configured = trim(\App\Core\Env::get('APP_BASE_PATH', ''));
    if ($configured !== '') {
        $base = '/' . trim($configured, '/');
        if ($base === '/') $base = '';
    } else {
        $dir = dirname((string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $base = ($dir === '/' || $dir === '.' || $dir === '\\') ? '' : rtrim(str_replace('\\', '/', $dir), '/');
    }
    return $base;
}

/** Prefix an application path such as "/bookings" with the installation base. Absolute URLs are returned unchanged. */
function app_url(string $path): string
{
    if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')) return $path;
    return app_base() . $path;
}

/** Remove the installation base from a request path so routes stay root-relative. */
function app_strip_base(mixed $path): string
{
    $path = is_string($path) ? $path : '/';

    $base = app_base();
    if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
        $path = substr($path, strlen($base));
    }
    return $path === '' ? '/' : $path;
}
