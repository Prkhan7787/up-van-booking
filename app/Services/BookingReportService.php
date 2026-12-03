<?php
declare(strict_types=1);
namespace App\Services;

use App\Database\BookingSoftDelete;
use App\Database\ConnectionFactory;
use PDO;

final class BookingReportService
{
    /** @return list<array{workflow_status:string,total:int}> */
    public function statusTotals(): array
    {
        $db = ConnectionFactory::connect('driver_auth_test');
        $where = BookingSoftDelete::available($db) ? ' WHERE deleted_at IS NULL' : '';
        $query = $db->prepare('SELECT workflow_status, COUNT(*) AS total FROM booking_requests' . $where . ' GROUP BY workflow_status ORDER BY workflow_status');
        $query->execute();

        return array_map(static fn (array $row): array => [
            'workflow_status' => (string)$row['workflow_status'],
            'total' => (int)$row['total'],
        ], $query->fetchAll(PDO::FETCH_ASSOC));
    }
}
