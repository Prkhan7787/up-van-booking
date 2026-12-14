<?php
declare(strict_types=1);
namespace App\Services;

use App\Contracts\DriverScheduleRepository;
use App\Core\AuthorizationException;
use App\Core\DriverAssignmentNotFoundException;
use App\Models\AuthenticatedPrincipal;

final class DriverScheduleService
{
    public function __construct(private readonly DriverScheduleRepository $schedule, private readonly AuthorizationPolicy $policy = new AuthorizationPolicy()) {}

    public function listing(AuthenticatedPrincipal $actor): array
    {
        $this->authorize($actor);
        $allDrivers = $this->canViewAllDrivers($actor);
        $owner = $allDrivers ? null : $actor->userId;
        return [
            'linked'=>$allDrivers || $this->schedule->isLinked($actor->userId),
            'allDrivers'=>$allDrivers,
            'assignments'=>$this->schedule->listAssignments($owner),
        ];
    }

    public function detail(AuthenticatedPrincipal $actor, int $assignmentId): array
    {
        $this->authorize($actor);
        if ($assignmentId < 1) throw new DriverAssignmentNotFoundException();
        $owner = $this->canViewAllDrivers($actor) ? null : $actor->userId;
        $assignment = $this->schedule->findAssignment($owner, $assignmentId);
        if ($assignment === null) throw new DriverAssignmentNotFoundException();
        $assignment['passengers'] = $this->schedule->listAssignmentPassengers($owner, $assignmentId);
        $route = json_decode((string)($assignment['route_context'] ?? ''), true);
        $assignment['travel_context'] = is_array($route) ? \App\Modules\Booking\TravelSnapshot::requestContext($route) : null;
        unset($assignment['route_context']);
        return $assignment;
    }

    private function authorize(AuthenticatedPrincipal $actor): void
    {
        if (!$this->policy->allows($actor->roles, 'driver.schedule.view')) throw new AuthorizationException();
    }

    private function canViewAllDrivers(AuthenticatedPrincipal $actor): bool
    {
        return array_intersect(['vehicle_officer','approver','admin'], $actor->roles) !== [];
    }
}
