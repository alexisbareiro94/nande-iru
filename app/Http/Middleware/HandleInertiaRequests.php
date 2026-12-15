<?php

namespace App\Http\Middleware;

use App\Services\EndOfMonthInvoicingReminderService;
use App\Services\PendingWorkOrderDataNotificationService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        if ($user !== null) {
            $user->loadMissing('tenant');
        }

        $alertaFinDeMes = null;
        if ($user !== null && ($user->isAdmin() || $user->isCajero())) {
            /** @var EndOfMonthInvoicingReminderService $reminderService */
            $reminderService = app(EndOfMonthInvoicingReminderService::class);
            $alertaFinDeMes = $reminderService->getInAppNotification((int) $user->tenant_id);
        }

        $ordenesPendientesFicha = null;
        if ($user !== null && ($user->isAdmin() || $user->isJefeTaller() || $user->isCajero())) {
            /** @var PendingWorkOrderDataNotificationService $pendingWorkOrderService */
            $pendingWorkOrderService = app(PendingWorkOrderDataNotificationService::class);
            $ordenesPendientesFicha = $pendingWorkOrderService->getInAppNotification((int) $user->tenant_id);
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                'tenant' => $user?->tenant,
            ],
            'alertaFinDeMes' => $alertaFinDeMes,
            'ordenesPendientesFicha' => $ordenesPendientesFicha,
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'postCobro' => $request->session()->get('postCobro'),
                'importErrors' => $request->session()->get('importErrors'),
            ],
        ];
    }
}
