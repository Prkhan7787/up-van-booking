<?php
declare(strict_types=1);
namespace App\Repositories;

use App\Contracts\DriverScheduleRepository;
use PDO;

final class PdoDriverScheduleRepository implements DriverScheduleRepository
{
    private readonly string $visibleBooking;

    public function __construct(private readonly PDO $db)
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || $db->getAttribute(PDO::ATTR_EMULATE_PREPARES) !== false) {
            throw new \InvalidArgumentException('Driver schedule requires native PDO MySQL prepared statements.');
        }
        $this->visibleBooking = \App\Database\BookingSoftDelete::available($db) ? ' AND b.deleted_at IS NULL' : '';
    }

    public function isLinked(int $userId): bool
    {
        $query = $this->db->prepare('SELECT id FROM drivers WHERE user_id = :user_id AND is_active = 1 LIMIT 1');
        $query->execute(['user_id'=>$userId]);
        return $query->fetchColumn() !== false;
    }

    public function listAssignments(?int $userId): array
    {
        $ownerClause = $userId === null ? '' : ' AND d.user_id = :user_id AND d.is_active = 1';
        $query = $this->db->prepare("SELECT a.id AS assignment_id, a.starts_at, a.ends_at, a.status AS assignment_status, v.label AS vehicle_label, d.display_name AS driver_name, b.request_number, b.pickup_location, b.dropoff_location, JSON_UNQUOTE(JSON_EXTRACT(b.a4_request_data, '$.fields.destination')) AS destination FROM drivers d INNER JOIN vehicle_assignments a ON a.driver_id = d.id INNER JOIN booking_requests b ON b.id = a.booking_request_id INNER JOIN vehicles v ON v.id = a.vehicle_id WHERE 1=1{$ownerClause} AND a.status IN ('active','completed') AND b.workflow_status IN ('assigned','completed') {$this->visibleBooking} ORDER BY a.id DESC");
        $query->execute($userId === null ? [] : ['user_id'=>$userId]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findAssignment(?int $userId, int $assignmentId): ?array
    {
        $ownerClause = $userId === null ? '' : ' AND d.user_id = :user_id AND d.is_active = 1';
        $query = $this->db->prepare("SELECT a.id AS assignment_id, a.booking_request_id, a.starts_at, a.ends_at, a.status AS assignment_status, v.label AS vehicle_label, v.registration_number, d.display_name AS driver_name, b.request_number, b.requester_name, b.coordinator_name, b.coordinator_phone, b.pickup_location, b.dropoff_location, JSON_UNQUOTE(JSON_EXTRACT(b.a4_request_data, '$.fields.requester_phone')) AS requester_phone, JSON_UNQUOTE(JSON_EXTRACT(b.a4_request_data, '$.fields.destination')) AS destination, JSON_EXTRACT(b.a4_request_data, '$.travel_context') AS route_context FROM drivers d INNER JOIN vehicle_assignments a ON a.driver_id = d.id INNER JOIN booking_requests b ON b.id = a.booking_request_id INNER JOIN vehicles v ON v.id = a.vehicle_id WHERE 1=1{$ownerClause} AND a.id = :assignment_id AND a.status IN ('active','completed') AND b.workflow_status IN ('assigned','completed') {$this->visibleBooking} LIMIT 1");
        $query->execute($userId === null ? ['assignment_id'=>$assignmentId] : ['user_id'=>$userId,'assignment_id'=>$assignmentId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function listAssignmentPassengers(?int $userId, int $assignmentId): array
    {
        $ownerClause = $userId === null ? '' : ' AND d.user_id = :user_id AND d.is_active = 1';
        $query = $this->db->prepare("SELECT p.display_name, p.affiliation FROM drivers d INNER JOIN vehicle_assignments a ON a.driver_id = d.id INNER JOIN booking_requests b ON b.id = a.booking_request_id INNER JOIN booking_passengers p ON p.booking_request_id = b.id WHERE 1=1{$ownerClause} AND a.id = :assignment_id AND a.status IN ('active','completed') AND b.workflow_status IN ('assigned','completed') {$this->visibleBooking} ORDER BY p.id");
        $query->execute($userId === null ? ['assignment_id'=>$assignmentId] : ['user_id'=>$userId,'assignment_id'=>$assignmentId]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }
}
