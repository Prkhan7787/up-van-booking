<?php
declare(strict_types=1);

namespace App\Modules\Notification;

/**
 * Notification recipients: every active admin and vehicle_officer account that has an e-mail.
 * Reads existing user data only through the site's existing connection. Stores nothing.
 */
final class RecipientDirectory
{
    /** @return list<string> distinct, valid e-mail addresses (case-insensitive de-duplication) */
    public static function allRecipients(): array
    {
        $db = \App\Database\ConnectionFactory::connect('auth_test');
        $query = $db->prepare(
            "SELECT DISTINCT u.email FROM users u
             INNER JOIN user_roles ur ON ur.user_id = u.id
             INNER JOIN roles r ON r.id = ur.role_id
             WHERE u.is_active = 1 AND u.deleted_at IS NULL AND r.name IN ('admin', 'vehicle_officer')
               AND u.email IS NOT NULL AND u.email <> ''
             LIMIT 500"
        );
        $query->execute();
        $seen = [];
        foreach ($query->fetchAll(\PDO::FETCH_COLUMN) as $email) {
            $address = is_string($email) ? trim($email) : '';
            if ($address === '' || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }
            $seen[strtolower($address)] = $address;
        }
        return array_values($seen);
    }
}
