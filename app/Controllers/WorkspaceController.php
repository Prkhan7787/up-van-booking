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

    /** Compatibility redirect for bookmarked links to the retired overview page. */
    public function dashboard(AuthenticatedPrincipal $principal): void
    {
        $policy = new AuthorizationPolicy();
        $location = ($_GET['tab'] ?? null) === 'system-log' && $policy->allows($principal->roles, 'logs.view')
            ? '/admin/system-logs'
            : $policy->landingPath($principal->roles);
        header('Location: ' . app_url($location), true, 303);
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
