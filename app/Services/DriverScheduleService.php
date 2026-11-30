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
        $owner = in_array('admin', $actor->roles, true) ? null : $actor->userId;
        return ['linked'=>$owner === null || $this->schedule->isLinked($owner),'assignments'=>$this->schedule->listAssignments($owner)];
    }

    public function detail(AuthenticatedPrincipal $actor, int $assignmentId): array
    {
        $this->authorize($actor);
        if ($assignmentId < 1) throw new DriverAssignmentNotFoundException();
        $owner = in_array('admin', $actor->roles, true) ? null : $actor->userId;
        $assignment = $this->schedule->findAssignment($owner, $assignmentId);
        if ($assignment === null) throw new DriverAssignmentNotFoundException();
        $assignment['passengers'] = $this->schedule->listAssignmentPassengers($owner, $assignmentId);
        return $assignment;
    }

    private function authorize(AuthenticatedPrincipal $actor): void
    {
        if (!$this->policy->allows($actor->roles, 'driver.schedule.view')) throw new AuthorizationException();
    }
}
