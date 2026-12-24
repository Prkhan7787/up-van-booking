<?php
declare(strict_types=1);

namespace App\Modules\Notification;

use PDO;

/** Bell lookups: requests still waiting for officer action. Prepared statements only, read-only. */
final class ResponsibleOfficerRepository
{
    /** Roles that see the bell: admin and vehicle_officer. */
    public const BELL_ROLES = ['vehicle_officer', 'admin'];
    /**
     * Officer-side statuses still waiting for action. pending_approval (executive decision) and
     * closed/assigned/completed rows are excluded.
     */
    public const PENDING_STATUSES = ['submitted', 'under_review', 'awaiting_assignment', 'awaiting_rejection_notice'];

    public function __construct(private readonly PDO $db)
    {
    }

    public function hasBellRole(int $userId): bool
    {
        $q = $this->db->prepare(
            'SELECT 1 FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
             WHERE u.id = :id AND u.is_active = 1 AND r.name IN (:r1, :r2) LIMIT 1'
        );
        $q->execute(['id' => $userId, 'r1' => self::BELL_ROLES[0], 'r2' => self::BELL_ROLES[1]]);
        return $q->fetchColumn() !== false;
    }

    /** Bell count: all open officer-side requests. $activeFilter is a constant SQL fragment chosen by BellCounter. */
    public function pendingCount(string $activeFilter = ''): int
    {
        $in = implode(',', array_fill(0, count(self::PENDING_STATUSES), '?'));
        $q = $this->db->prepare("SELECT COUNT(*) FROM booking_requests WHERE workflow_status IN ($in)" . $activeFilter);
        $q->execute(self::PENDING_STATUSES);
        return (int)$q->fetchColumn();
    }

    /**
     * Bell list: all open officer-side requests, newest first. Read-only.
     * @return list<array{id:int,request_number:string,workflow_status:string,submitted_at:?string,requester_name:?string}>
     */
    public function pendingItems(int $limit, bool $softDeleteAvailable): array
    {
        $limit = max(1, min(20, $limit));
        $in = implode(',', array_fill(0, count(self::PENDING_STATUSES), '?'));
        $del = $softDeleteAvailable ? ' AND b.deleted_at IS NULL' : '';
        $q = $this->db->prepare(
            "SELECT b.id, b.request_number, b.workflow_status, b.submitted_at, u.display_name AS requester_name
               FROM booking_requests b
               LEFT JOIN users u ON u.id = b.requester_id
              WHERE b.workflow_status IN ($in)$del
              ORDER BY b.submitted_at DESC, b.id DESC
              LIMIT $limit"
        );
        $q->execute(self::PENDING_STATUSES);
        $rows = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rows[] = [
                'id' => (int)$r['id'],
                'request_number' => (string)$r['request_number'],
                'workflow_status' => (string)$r['workflow_status'],
                'submitted_at' => $r['submitted_at'] === null ? null : (string)$r['submitted_at'],
                'requester_name' => $r['requester_name'] === null ? null : (string)$r['requester_name'],
            ];
        }
        return $rows;
    }
}
