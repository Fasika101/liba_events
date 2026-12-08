<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $companyId = auth()->user()->requireCompanyId();

        $events = Event::forCompany($companyId)
            ->withCount('tickets')
            ->withSum('tickets', 'price_paid')
            ->orderByRaw('COALESCE(held_at, end_at, start_at) DESC')
            ->orderByDesc('id')
            ->take(6)
            ->get();

        // Prefer the event with the newest ticket sale so Mini App + agent sales are both counted.
        $latestSoldEventId = Ticket::query()
            ->whereHas('event', fn ($q) => $q->withTrashed()->where('company_id', $companyId))
            ->orderByDesc('sold_at')
            ->orderByDesc('id')
            ->value('event_id');

        $latestEvent = $latestSoldEventId
            ? Event::withTrashed()
                ->forCompany($companyId)
                ->withCount('tickets')
                ->withSum('tickets', 'price_paid')
                ->whereKey($latestSoldEventId)
                ->first()
            : $events->first();

        if ($latestEvent) {
            // Explicit all-channel totals (agents + Mini App / self).
            $latestEvent->setAttribute(
                'tickets_sum_price_paid',
                (float) Ticket::query()->where('event_id', $latestEvent->id)->sum('price_paid')
            );
            $latestEvent->setAttribute(
                'tickets_count',
                (int) Ticket::query()->where('event_id', $latestEvent->id)->count()
            );
        }

        $agentStats = User::where('role', 'agent')
            ->where('company_id', $companyId)
            ->withCount('tickets')
            ->withSum('tickets', 'price_paid')
            ->orderByDesc('tickets_count')
            ->take(10)
            ->get();

        $ticketQuery = Ticket::whereHas('event', fn ($q) => $q->withTrashed()->where('company_id', $companyId));

        $miniAppTickets = (clone $ticketQuery)
            ->where(function ($q) {
                $q->whereNull('agent_id')
                    ->orWhere('source', 'self');
            });

        $salesChannels = collect([
            (object) [
                'name' => 'Mini App',
                'is_mini_app' => true,
                'tickets_count' => (clone $miniAppTickets)->count(),
                'tickets_sum_price_paid' => (clone $miniAppTickets)->sum('price_paid'),
            ],
        ])->concat($agentStats->map(fn (User $agent) => (object) [
            'name' => $agent->name,
            'is_mini_app' => false,
            'tickets_count' => $agent->tickets_count,
            'tickets_sum_price_paid' => $agent->tickets_sum_price_paid,
        ]))->sortByDesc('tickets_count')->values();

        $activeEventTicketQuery = DB::table('tickets')
            ->join('events', 'events.id', '=', 'tickets.event_id')
            ->where('events.company_id', $companyId)
            ->where('events.status', 'active')
            ->whereNull('events.deleted_at');

        $agentRowsByEvent = (clone $activeEventTicketQuery)
            ->join('users', 'users.id', '=', 'tickets.agent_id')
            ->whereNotNull('tickets.agent_id')
            ->where(function ($q) {
                $q->whereNull('tickets.source')
                    ->orWhere('tickets.source', '!=', 'self');
            })
            ->groupBy(
                'events.id',
                'events.title',
                'events.start_at',
                'events.currency',
                'users.id',
                'users.name'
            )
            ->orderByDesc(DB::raw('COUNT(*)'))
            ->select([
                'events.id as event_id',
                'events.title as event_title',
                'events.start_at',
                'events.currency',
                'users.id as agent_id',
                'users.name as agent_name',
                DB::raw('COUNT(*) as tickets_count'),
                DB::raw('SUM(tickets.price_paid) as revenue'),
            ])
            ->get()
            ->groupBy('event_id');

        $miniAppByEvent = (clone $activeEventTicketQuery)
            ->where(function ($q) {
                $q->whereNull('tickets.agent_id')
                    ->orWhere('tickets.source', 'self');
            })
            ->groupBy(
                'events.id',
                'events.title',
                'events.start_at',
                'events.currency'
            )
            ->select([
                'events.id as event_id',
                'events.title as event_title',
                'events.start_at',
                'events.currency',
                DB::raw('COUNT(*) as tickets_count'),
                DB::raw('SUM(tickets.price_paid) as revenue'),
            ])
            ->get()
            ->keyBy('event_id');

        $eventIds = $agentRowsByEvent->keys()
            ->merge($miniAppByEvent->keys())
            ->unique()
            ->values();

        $agentPerformanceByEvent = $eventIds->map(function ($eventId) use ($agentRowsByEvent, $miniAppByEvent) {
            $agentRows = $agentRowsByEvent->get($eventId, collect());
            $mini = $miniAppByEvent->get($eventId);
            $meta = $agentRows->first() ?? $mini;

            $sellers = collect();
            if ($mini && (int) $mini->tickets_count > 0) {
                $sellers->push((object) [
                    'agent_id' => null,
                    'agent_name' => 'Mini App',
                    'is_mini_app' => true,
                    'tickets_count' => (int) $mini->tickets_count,
                    'revenue' => (float) $mini->revenue,
                ]);
            }

            $sellers = $sellers->concat($agentRows->map(fn ($row) => (object) [
                'agent_id' => $row->agent_id,
                'agent_name' => $row->agent_name,
                'is_mini_app' => false,
                'tickets_count' => (int) $row->tickets_count,
                'revenue' => (float) $row->revenue,
            ]))->values();

            return (object) [
                'event_id' => $meta->event_id,
                'event_title' => $meta->event_title,
                'start_at' => $meta->start_at,
                'currency' => $meta->currency ?: 'ETB',
                'total_tickets' => (int) $sellers->sum('tickets_count'),
                'total_revenue' => (float) $sellers->sum('revenue'),
                'agents' => $sellers,
            ];
        })
            // Latest events first — keep the dashboard short.
            ->sortByDesc(fn ($event) => $event->start_at)
            ->take(5)
            ->values();

        $summary = [
            'events'  => Event::forCompany($companyId)->count(),
            'tickets' => (clone $ticketQuery)->count(),
            'revenue' => (clone $ticketQuery)->sum('price_paid'),
            'latest_event_revenue' => (float) ($latestEvent->tickets_sum_price_paid ?? 0),
            'latest_event_tickets' => (int) ($latestEvent->tickets_count ?? 0),
            'latest_event_title' => $latestEvent?->title,
        ];

        return view('admin.dashboard', compact(
            'events',
            'latestEvent',
            'agentStats',
            'salesChannels',
            'agentPerformanceByEvent',
            'summary'
        ));
    }
}
