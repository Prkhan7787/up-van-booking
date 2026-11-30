<?php
declare(strict_types=1);
namespace App\Core;

final class ErrorReporter
{
    public static function report(\Throwable $error, ?string $correlationId = null, string $stage = 'controller'): string
    {
        // Deliberately do not stringify the exception; PDO messages can include identifiers or DSNs.
        $correlationId ??= bin2hex(random_bytes(12));
        error_log(self::safeRecord($correlationId, $error, $stage));
        return $correlationId;
    }

    public static function safeRecord(string $correlationId, ?\Throwable $error = null, string $stage = 'controller'): string
    {
        if (!preg_match('/^[a-f0-9]{24}$/D', $correlationId)) throw new \InvalidArgumentException('Invalid correlation identifier.');
        $record = ['event' => 'web.request_failed', 'correlation_id' => $correlationId];
        if ($error !== null) {
            $record['stage'] = $stage;
            // Anonymous PHP class names can contain the source path and line number.
            $record['error_class'] = (new \ReflectionClass($error))->isAnonymous() ? 'anonymous_throwable' : $error::class;
            if ($error instanceof \App\Database\SafetyException && $error->getMessage() === 'PDO MySQL driver is unavailable.') {
                $record['stage'] = $stage . '.pdo_mysql_missing';
            } elseif ($error instanceof \App\Database\SafeDatabaseException && $error->duringConnect) {
                $record['stage'] = $stage . '.pdo_connect';
            }
        }
        return json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
