<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\View;
use App\Services\UiFoundationService;
use App\Services\AuthorizationPolicy;
use App\Models\AuthenticatedPrincipal;

final class WorkspaceController
{
    public function __construct(private ?UiFoundationService $ui = null)
    {
        $this->ui ??= new UiFoundationService();
    }

    /** Minimal authenticated landing page; role-specific business modules remain separate work. */
    public function dashboard(AuthenticatedPrincipal $principal): void
    {
        $canViewReports = (new AuthorizationPolicy())->allows($principal->roles, 'reports.view');
        $reportRows = [];
        $reportTotal = 0;
        $reportsAvailable = false;
        if ($canViewReports && \App\Core\BookingRuntimeFeature::officerReadEnabled()) {
            $statusTotals = (new \App\Services\BookingReportService())->statusTotals();
            $summaryByLabel = [];
            foreach ($statusTotals as $row) {
                [$statusLabel] = \App\Modules\Booking\OfficerBookingDisplay::status($row['workflow_status']);
                $summaryByLabel[$statusLabel] = ($summaryByLabel[$statusLabel] ?? 0) + $row['total'];
            }
            foreach ($summaryByLabel as $statusLabel => $total) {
                $reportRows[] = ['status_label' => $statusLabel, 'total' => $total];
            }
            $reportTotal = array_sum(array_column($reportRows, 'total'));
            $reportsAvailable = true;
        }

        View::renderWithWorkspaceLayout('auth/dashboard', [
            'pageTitle'=>'พื้นที่ผู้ใช้',
            'activeNav'=>'dashboard',
            'roles'=>$principal->roles,
            'workspaceAuthenticated'=>true,
            'workspaceRoles'=>$principal->roles,
            'canViewReports'=>$canViewReports,
            'reportRows'=>$reportRows,
            'reportTotal'=>$reportTotal,
            'reportsAvailable'=>$reportsAvailable,
        ]);
    }

    public function previewDashboards(): void
    {
        View::renderWithWorkspaceLayout('previews/dashboards', [
            'pageTitle'=>'ตัวอย่าง Dashboard ตามบทบาท',
            'activeNav'=>'dashboards',
            'dashboards'=>$this->ui->dashboardPreviews(),
        ]);
    }
}
