<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/* Console d'administration : KPI, timeline, top matchs, ventes récentes. */
class AdminDashboardController extends Controller
{
    public function __construct(
        protected AnalyticsService $analyticsService
    ) {}

    /* GET /api/admin/dashboard?days=7|14|30|90 */
    public function index(Request $request): JsonResponse
    {
        $days = $this->normalizeDays((int) $request->query('days', 30));

        return response()->json([
            'user' => $request->user()?->toFrontend(),
            'stats' => $this->analyticsService->getAdminGlobalStats(),
            'salesTimeline' => $this->analyticsService->getSalesTimeline($days),
            'topEvents' => $this->analyticsService->getTopEvents(5),
            'categoryBreakdown' => $this->analyticsService->getCategoryBreakdown(),
            'salesBreakdown' => $this->analyticsService->getSalesBreakdown(),
            'recentUsers' => $this->analyticsService->getRecentUsers(5),
            'recentOrders' => $this->analyticsService->getRecentOrders(6),
            'selectedDays' => $days,
        ]);
    }

    /* GET /api/admin/dashboard/timeline?days=… — recharge uniquement le graphique. */
    public function timeline(Request $request): JsonResponse
    {
        $days = $this->normalizeDays((int) $request->query('days', 30));

        return response()->json($this->analyticsService->getSalesTimeline($days));
    }

    /* Périodes autorisées, 30 jours par défaut. */
    private function normalizeDays(int $days): int
    {
        return in_array($days, [7, 14, 30, 90], true) ? $days : 30;
    }
}
