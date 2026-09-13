<?php

namespace App\Http\Controllers;

use App\Services\NotificationSettings;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class NotificationController extends Controller
{
    /**
     * Live bell payload (polled by the navbar every ~30s).
     * Reuses the same NotificationSettings source as the
     * server-rendered bell so toggles stay in sync.
     */
    public function live(): JsonResponse
    {
        NotificationSettings::flushCache();

        $inApp = NotificationSettings::inApp();
        $items = NotificationSettings::bellItems(5);
        $badge = NotificationSettings::badgeCount();

        $payload = array_map(function ($notif) {
            $loggedAt = null;
            $timeAgo = '';
            try {
                if (! empty($notif->logged_at)) {
                    $loggedAt = Carbon::parse($notif->logged_at);
                    $timeAgo = $loggedAt->diffForHumans();
                }
            } catch (\Throwable $e) {
                $loggedAt = null;
                $timeAgo = '';
            }

            return [
                'action' => (string) ($notif->action ?? ''),
                'module' => (string) ($notif->module ?? ''),
                'time_ago' => $timeAgo,
                'logged_at' => $loggedAt?->toIso8601String(),
                'severity' => (string) ($notif->severity ?? 'Info'),
            ];
        }, $items);

        return response()->json([
            'in_app' => $inApp,
            'badge' => $badge,
            'display_badge' => $badge > 0 ? (string) min($badge, 9) : null,
            'pending_claims' => NotificationSettings::pendingClaimsCount(),
            'items' => $payload,
            'fetched_at' => now()->toIso8601String(),
        ]);
    }
}
