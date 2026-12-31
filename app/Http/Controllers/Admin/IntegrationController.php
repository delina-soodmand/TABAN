<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\ExternalIntegration;
use App\Models\IntegrationLog;
use Illuminate\View\View;

/**
 * External integrations (PACS / RIS / HIS / SMS / payment) and their last logs.
 *
 * Security: ExternalIntegration::$hidden contains secret_encrypted, so the
 * encrypted secret is never passed to the view. This page is read-only.
 */
class IntegrationController extends Controller
{
    use InteractsWithAdminPanel;

    public function index(): View
    {
        $integrations = ExternalIntegration::query()
            ->withCount('integration_logs')
            ->orderBy('system_name')
            ->get();

        $logs = IntegrationLog::query()
            ->with('external_integration')
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $enabledCount = $integrations->filter(static fn (ExternalIntegration $i): bool => (bool) $i->is_enabled)->count();

        return view('admin.pages.integrations.index', array_merge([
            'integrations' => $integrations,
            'logs' => $logs,
            'enabledCount' => $enabledCount,
        ], $this->adminLayoutData()));
    }
}
