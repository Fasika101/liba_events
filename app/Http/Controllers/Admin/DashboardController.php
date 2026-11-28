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
            ->latest('start_at')
            ->take(6)
            ->get();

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

        $agentPerformanceByEvent = DB::table('tickets')
            ->join('events', 'events.id', '=', 'tickets.event_id')
            ->join('users', 'users.id', '=', 'tickets.agent_id')
            ->where('events.company_id', $companyId)
            ->where('events.status', 'active')
            ->whereNull('events.deleted_at')
            ->whereNotNull('tickets.agent_id')
            ->groupBy(
                'events.id',
                'events.title',
                'events.start_at',
                'events.currency',
                'users.id',
                'users.name'
            )
            ->orderByDesc('events.start_at')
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
            ->groupBy('event_id')
            ->map(function ($rows) {
                $first = $rows->first();

                return (object) [
                    'event_id' => $first->event_id,
                    'event_title' => $first->event_title,
                    'start_at' => $first->start_at,
                    'currency' => $first->currency ?: 'ETB',
                    'total_tickets' => (int) $rows->sum('tickets_count'),
                    'total_revenue' => (float) $rows->sum('revenue'),
                    'agents' => $rows->map(fn ($row) => (object) [
                        'agent_id' => $row->agent_id,
                        'agent_name' => $row->agent_name,
                        'tickets_count' => (int) $row->tickets_count,
                        'revenue' => (float) $row->revenue,
                    ])->values(),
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
        ];

        return view('admin.dashboard', compact(
            'events',
            'agentStats',
            'salesChannels',
            'agentPerformanceByEvent',
            'summary'
        ));
    }
}
