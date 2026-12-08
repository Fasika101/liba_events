<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Ticket;

class LatestEventSales
{
    /**
     * Most recently created event for the company, with all-channel sales totals.
     *
     * @return array{
     *   event: ?Event,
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
        $event = Event::forCompany($companyId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        $empty = [
            'event' => $event,
            'tickets' => 0,
            'revenue' => 0.0,
            'agent_tickets' => 0,
            'agent_revenue' => 0.0,
            'mini_app_tickets' => 0,
            'mini_app_revenue' => 0.0,
        ];

        if (! $event) {
            return $empty;
        }

        $base = Ticket::query()->where('event_id', $event->id);

        $miniApp = (clone $base)->where(function ($q) {
            $q->whereNull('agent_id')->orWhere('source', 'self');
        });

        $agent = (clone $base)
            ->whereNotNull('agent_id')
            ->where(function ($q) {
                $q->whereNull('source')->orWhere('source', '!=', 'self');
            });

        return [
            'event' => $event,
            'tickets' => (clone $base)->count(),
            'revenue' => (float) (clone $base)->sum('price_paid'),
            'agent_tickets' => (clone $agent)->count(),
            'agent_revenue' => (float) (clone $agent)->sum('price_paid'),
            'mini_app_tickets' => (clone $miniApp)->count(),
            'mini_app_revenue' => (float) (clone $miniApp)->sum('price_paid'),
        ];
    }
}
