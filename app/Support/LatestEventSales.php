<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Ticket;
use Illuminate\Support\Collection;

class LatestEventSales
{
    /**
     * Sales for the latest event day: the event day of the most recently created
     * event, plus every other event held on that same day.
     *
     * @return array{
     *   event: ?Event,
     *   events: Collection<int, Event>,
     *   day: ?\Illuminate\Support\Carbon,
     *   tickets: int,
     *   revenue: float,
     *   agent_tickets: int,
     *   agent_revenue: float,
     *   mini_app_tickets: int,
     *   mini_app_revenue: float
     * }
     */
    public static function forCompany(int $companyId): array
    {
        $anchor = Event::forCompany($companyId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        $day = $anchor?->heldAt()?->copy()->startOfDay();

        $events = $day
            ? Event::forCompany($companyId)
                ->whereRaw('DATE(COALESCE(held_at, end_at, start_at)) = ?', [$day->toDateString()])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get()
            : collect();

        $result = [
            'event' => $anchor,
            'events' => $events,
            'day' => $day,
            'tickets' => 0,
            'revenue' => 0.0,
            'agent_tickets' => 0,
            'agent_revenue' => 0.0,
            'mini_app_tickets' => 0,
            'mini_app_revenue' => 0.0,
        ];

        if ($events->isEmpty()) {
            return $result;
        }

        $base = Ticket::query()->whereIn('event_id', $events->pluck('id'));

        $miniApp = (clone $base)->where(function ($q) {
            $q->whereNull('agent_id')->orWhere('source', 'self');
        });

        $agent = (clone $base)
            ->whereNotNull('agent_id')
            ->where(function ($q) {
                $q->whereNull('source')->orWhere('source', '!=', 'self');
            });

        return array_merge($result, [
            'tickets' => (clone $base)->count(),
            'revenue' => (float) (clone $base)->sum('price_paid'),
            'agent_tickets' => (clone $agent)->count(),
            'agent_revenue' => (float) (clone $agent)->sum('price_paid'),
            'mini_app_tickets' => (clone $miniApp)->count(),
            'mini_app_revenue' => (float) (clone $miniApp)->sum('price_paid'),
        ]);
    }
}
