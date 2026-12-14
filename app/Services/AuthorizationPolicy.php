<?php
declare(strict_types=1);
namespace App\Services;

final class AuthorizationPolicy
{
    /** Server-owned permission map. Unknown permissions and unknown roles are denied. */
    private const PERMISSIONS = [
        'booking.view_all' => ['vehicle_officer', 'approver', 'admin'],
        'form.preview.view' => ['requester', 'vehicle_officer', 'approver', 'admin', 'driver'],
        'form.preview.fields.edit' => ['requester', 'vehicle_officer', 'approver', 'admin', 'driver'],
        'form.vehicle_fields.edit' => ['requester', 'vehicle_officer', 'approver', 'admin', 'driver'],
        'form.section3.edit' => ['vehicle_officer', 'approver', 'admin'],
        'workspace.view' => ['requester', 'vehicle_officer', 'approver', 'admin', 'driver'],
        'dashboard.view' => ['vehicle_officer', 'approver', 'admin'],
        'travel_estimate.view' => ['vehicle_officer', 'approver', 'admin'],
        'booking.draft.create' => ['requester', 'vehicle_officer', 'approver', 'admin', 'driver'],
        'booking.draft.update_own' => ['requester', 'vehicle_officer', 'approver', 'admin', 'driver'],
        'booking.draft.clear_own' => ['requester', 'vehicle_officer', 'approver', 'admin', 'driver'],
        'booking.draft.delete_own' => ['requester', 'vehicle_officer', 'approver', 'admin', 'driver'],
        'booking.submitted.delete_own' => ['requester', 'vehicle_officer', 'approver', 'admin', 'driver'],
        // Still ownership-scoped by the deletion service and database query.
        'booking.request.delete_own' => ['requester', 'vehicle_officer', 'approver', 'admin', 'driver'],
        'booking.submit_own' => ['requester', 'vehicle_officer', 'admin', 'approver', 'driver'],
        'booking.view_own' => ['requester', 'vehicle_officer', 'approver', 'admin', 'driver'],
        'booking.officer_queue.view' => ['vehicle_officer', 'approver', 'admin'],
        'booking.officer_request.edit' => ['vehicle_officer', 'approver', 'admin'],
        'booking.officer_request.delete' => ['vehicle_officer', 'approver', 'admin'],
        'booking.review' => ['vehicle_officer', 'approver', 'admin'],
        'booking.propose' => ['vehicle_officer', 'approver', 'admin'],
        'booking.officer_request.forward' => ['vehicle_officer', 'approver', 'admin'],
        'booking.officer_request.notify' => ['vehicle_officer', 'approver', 'admin'],
        'booking.officer_request.recall' => ['vehicle_officer', 'approver', 'admin'],
        'booking.director_queue.view' => ['vehicle_officer', 'approver', 'admin'],
        'booking.section3_draft.edit' => ['vehicle_officer', 'approver', 'admin'],
        'booking.receive_decision' => ['vehicle_officer', 'approver', 'admin'],
        'assignment.create' => ['vehicle_officer', 'approver', 'admin'],
        'vehicles.manage' => ['vehicle_officer', 'approver', 'admin'],
        'vehicles.admin' => ['vehicle_officer', 'approver', 'admin'],
        'drivers.manage' => ['vehicle_officer', 'approver', 'admin'],
        'driver.dashboard.view' => ['vehicle_officer', 'approver', 'admin', 'driver'],
        'driver.schedule.view' => ['vehicle_officer', 'approver', 'admin', 'driver'],
        'calendar.view' => ['requester', 'vehicle_officer', 'approver', 'admin', 'driver'],
        'booking.pending.view' => ['vehicle_officer', 'approver', 'admin'],
        'booking.signature.own' => ['requester','vehicle_officer','approver','admin','driver'],
        'users.manage' => ['vehicle_officer', 'approver', 'admin'],
        'users.microsoft.manage' => ['admin'],
        'system.manage' => ['vehicle_officer', 'approver', 'admin'],
        'reports.view' => ['vehicle_officer', 'approver', 'admin'],
        'logs.view' => ['admin'],
    ];

    /** @param list<string> $roles */
    public function allows(array $roles, string $permission): bool
    {
        $allowedRoles = self::PERMISSIONS[$permission] ?? null;
        if ($allowedRoles === null) return false;
        foreach ($roles as $role) {
            if (!in_array($role, ['requester', 'vehicle_officer', 'approver', 'admin', 'driver'], true)) continue;
            if (in_array($role, $allowedRoles, true)) return true;
        }
        return false;
    }

    /** Select the first destination the authenticated role set may use. */
    public function landingPath(array $roles): string
    {
        if ($this->allows($roles, 'booking.officer_queue.view')) return '/officer/booking-requests';
        if ($this->allows($roles, 'booking.director_queue.view')) return '/executive/documents';
        if ($roles === ['driver']) return '/driver/dashboard';
        if ($this->allows($roles, 'booking.view_own')) return '/my/booking-requests';
        return '/';
    }
}
