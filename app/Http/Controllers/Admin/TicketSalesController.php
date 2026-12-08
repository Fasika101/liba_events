<?php

namespace App\Http\Controllers\Admin;

use App\Exports\EventBuyersExport;
use App\Http\Controllers\Controller;
use App\Mail\TicketReceiptMail;
use App\Models\Event;
use App\Models\Ticket;
use App\Models\TicketOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;

class TicketSalesController extends Controller
{
    /** Overview: one card per event with totals */
    public function index()
    {
        $companyId = auth()->user()->requireCompanyId();

        $events = Event::withTrashed()
            ->forCompany($companyId)
            ->withCount('tickets')
            ->withSum('tickets', 'price_paid')
            ->orderByRaw('COALESCE(held_at, end_at, start_at) DESC')
            ->orderByDesc('id')
            ->get();

        $totalTickets = $events->sum('tickets_count');
        $totalRevenue = $events->sum('tickets_sum_price_paid');
        $latestEvent = $this->resolveLatestEvent($companyId);

        return view('admin.ticket-sales.index', compact('events', 'totalTickets', 'totalRevenue', 'latestEvent'));
    }

    /**
     * Event with the most recent sale (agent or Mini App). Totals include every ticket.
     */
    private function resolveLatestEvent(int $companyId): ?Event
    {
        $eventId = Ticket::query()
            ->whereHas('event', fn ($q) => $q->withTrashed()->where('company_id', $companyId))
            ->orderByDesc('sold_at')
            ->orderByDesc('id')
            ->value('event_id');

        $query = Event::withTrashed()
            ->forCompany($companyId)
            ->withCount('tickets')
            ->withSum('tickets', 'price_paid');

        $event = $eventId
            ? (clone $query)->whereKey($eventId)->first()
            : null;

        $event ??= $query
            ->orderByRaw('COALESCE(held_at, end_at, start_at) DESC')
            ->orderByDesc('id')
            ->first();

        if ($event) {
            // Force all-channel totals (agents + Mini App), not a filtered subset.
            $event->setAttribute(
                'tickets_sum_price_paid',
                (float) Ticket::query()->where('event_id', $event->id)->sum('price_paid')
            );
            $event->setAttribute(
                'tickets_count',
                (int) Ticket::query()->where('event_id', $event->id)->count()
            );
        }

        return $event;
    }

    /** Detail: all buyers for a single event */
    public function show(Event $event)
    {
        $tickets = Ticket::with('agent')
            ->where('event_id', $event->id)
            ->latest('sold_at')
            ->get();

        $totalRevenue = $tickets->sum('price_paid');
        $agentSummary = $tickets->groupBy(function (Ticket $ticket) {
            return $ticket->agent_id ? 'agent:'.$ticket->agent_id : 'mini_app';
        })->map(fn ($group) => [
            'name' => $group->first()->soldByLabel(),
            'is_mini_app' => $group->first()->agent_id === null,
            'count' => $group->count(),
            'revenue' => $group->sum('price_paid'),
        ])->sortByDesc('count');

        return view('admin.ticket-sales.show', compact('event', 'tickets', 'totalRevenue', 'agentSummary'));
    }

    /**
     * Printable / save-as-image receipt (same view as agents, scoped to company events).
     */
    public function receipt(Event $event, Ticket $ticket)
    {
        $this->authorizeTicketInEvent($event, $ticket);

        $ticket->load('event', 'agent');

        return view('agent.tickets.receipt', [
            'ticket' => $ticket,
            'ticketReceiptViewer' => 'admin',
        ]);
    }

    /**
     * Email a summary receipt to the buyer (requires buyer email on the ticket).
     */
    public function sendReceiptEmail(Event $event, Ticket $ticket)
    {
        $this->authorizeTicketInEvent($event, $ticket);

        $ticket->load('event', 'agent');

        if (! $ticket->buyer_email) {
            return back()->withErrors([
                'send_receipt' => 'This ticket has no buyer email. Add one and save the ticket, then try again.',
            ]);
        }

        Mail::to($ticket->buyer_email)->send(new TicketReceiptMail($ticket));

        return back()->with('status', 'Receipt sent to '.$ticket->buyer_email.'.');
    }

    /** Export ALL buyers for a single event as Excel */
    public function export(Event $event)
    {
        $tickets = Ticket::with('agent')
            ->where('event_id', $event->id)
            ->latest('sold_at')
            ->get();

        $event->loadMissing('company');
        $filename = 'buyers-'.\Illuminate\Support\Str::slug($event->title).'-'.now()->format('Y-m-d').'.xlsx';

        return Excel::download(new EventBuyersExport($event, $tickets), $filename);
    }

    /** Export with chosen columns (POST with columns[]) */
    public function exportSelected(Request $request, Event $event)
    {
        $columns = array_filter((array) $request->input('columns', []));

        $tickets = Ticket::with('agent')
            ->where('event_id', $event->id)
            ->latest('sold_at')
            ->get();

        $event->loadMissing('company');

        $colCount = count($columns) ?: 'all';
        $filename = 'buyers-'.\Illuminate\Support\Str::slug($event->title)
                  .'-cols-'.$colCount.'-'.now()->format('Y-m-d').'.xlsx';

        return Excel::download(new EventBuyersExport($event, $tickets, $columns), $filename);
    }

    public function edit(Event $event, Ticket $ticket)
    {
        $this->authorizeTicketInEvent($event, $ticket);
        $ticket->loadMissing('agent');

        return view('admin.ticket-sales.edit', compact('event', 'ticket'));
    }

    public function update(Request $request, Event $event, Ticket $ticket)
    {
        $this->authorizeTicketInEvent($event, $ticket);

        $data = $request->validate([
            'buyer_name' => ['required', 'string', 'max:255'],
            'buyer_email' => ['nullable', 'email', 'max:255'],
            'buyer_phone' => ['required', 'regex:/^\+251[0-9]{9}$/'],
            'buyer_address' => ['nullable', 'string', 'max:500'],
            'buyer_occupation' => ['nullable', 'string', 'max:150'],
            'yeneshaa_abat' => ['required', 'in:0,1'],
            'price_paid' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
        ], [
            'buyer_phone.required' => 'Phone number is required.',
            'buyer_phone.regex' => 'Phone number must be exactly 9 digits after +251 (e.g. +251912345678).',
            'yeneshaa_abat.required' => 'Please select Yes or No for Yeneshaa Abat.',
            'yeneshaa_abat.in' => 'Yeneshaa Abat must be Yes or No.',
        ]);

        // agent_id / event_id / ticket_code / sold_at are immutable — admin cannot reassign who sold the ticket.
        $ticket->update([
            'buyer_name' => $data['buyer_name'],
            'buyer_email' => $data['buyer_email'] ?? null,
            'buyer_phone' => $data['buyer_phone'],
            'buyer_address' => $data['buyer_address'] ?? null,
            'buyer_occupation' => $data['buyer_occupation'] ?? null,
            'yeneshaa_abat' => (bool) (int) $data['yeneshaa_abat'],
            'price_paid' => $data['price_paid'],
            'currency' => strtoupper($data['currency']),
        ]);

        return redirect()->route('admin.ticket-sales.show', $event)->with('status', 'Ticket updated successfully.');
    }

    /**
     * Permanently remove a sold ticket (agent or Mini App). Restores capacity/revenue counts.
     */
    public function destroy(Event $event, Ticket $ticket)
    {
        $this->authorizeTicketInEvent($event, $ticket);

        if (! auth()->user()->isAdmin()) {
            abort(403);
        }

        $code = $ticket->ticket_code;

        DB::transaction(function () use ($ticket) {
            $ticket = Ticket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            // If this ticket came from an online order, cancel that order and detach first.
            $order = TicketOrder::query()
                ->where('ticket_id', $ticket->id)
                ->lockForUpdate()
                ->first();

            if ($order) {
                $order->update([
                    'ticket_id' => null,
                    'status' => TicketOrder::STATUS_CANCELLED,
                    'reviewed_by' => auth()->id(),
                    'reviewed_at' => now(),
                    'admin_note' => $order->admin_note ?: 'Ticket deleted by organization admin from Ticket Sales.',
                ]);
            }

            $ticket->delete();
        });

        return redirect()
            ->route('admin.ticket-sales.show', $event)
            ->with('status', 'Ticket '.$code.' deleted. Capacity and revenue updated.');
    }

    private function authorizeTicketInEvent(Event $event, Ticket $ticket): void
    {
        if ((int) $ticket->event_id !== (int) $event->id) {
            abort(404);
        }

        $companyId = auth()->user()->requireCompanyId();
        $event->loadMissing('company');

        if ((int) $event->company_id !== (int) $companyId) {
            abort(403);
        }
    }
}
