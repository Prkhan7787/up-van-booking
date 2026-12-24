<?php
declare(strict_types=1);

namespace App\Modules\Notification;

use App\Core\SessionManager;
use App\Database\ConnectionFactory;

/**
 * Bell data for the header. Uses the authenticated session user only (never a request parameter).
 * Shown to admin and vehicle_officer accounts; all of them see the same open requests.
 * On any failure it returns zero and an empty list (the bell stays hidden, no error page).
 */
final class BellCounter
{
    /** @return array{count:int,items:list<array{id:int,request_number:string,workflow_status:string,submitted_at:?string,requester_name:?string}>} */
    public static function forCurrentUser(int $itemLimit = 10): array
    {
        $empty = ['count' => 0, 'items' => []];
        try {
            $claims = (new SessionManager())->claims(null, SessionManager::IDLE_TIMEOUT_SECONDS, SessionManager::ABSOLUTE_TIMEOUT_SECONDS, false);
            if ($claims === null) {
                return $empty;
            }
            $repo = new ResponsibleOfficerRepository(ConnectionFactory::connect('auth_test'));
            if (!$repo->hasBellRole((int)$claims['user_id'])) {
                return $empty;
            }
            return [
                'count' => $repo->pendingCount(' AND deleted_at IS NULL'),
                'items' => $repo->pendingItems($itemLimit, true),
            ];
        } catch (\Throwable $e) {
            return $empty;
        }
    }
}
