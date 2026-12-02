<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\TransactionDetail;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public function index(Request $request, string $station)
    {
        abort_unless(in_array($station, ['barista', 'kitchen'], true), 404);
        abort_unless(auth()->user()->can("view-{$station}-tickets"), 403);

        // Open bills (waiter / QR / bayar nanti) are cooked before payment,
        // so they show up alongside paid orders.
        // Cancelled orders stay visible (marked) so the station stops making them.
        $tickets = Transaction::whereIn('status', [Transaction::STATUS_OPEN, Transaction::STATUS_PAID, Transaction::STATUS_CANCELLED])
            ->where('created_at', '>=', now()->subDay())
            ->whereHas('details', fn ($q) => $q->where('station', $station))
            ->with(['details' => fn ($q) => $q->where('station', $station)->orderBy('id')->with('product')])
            ->orderBy('created_at')
            ->get();

        // Orders whose items are all ready go to the end of the board.
        $tickets = $tickets->sortBy(fn ($t) => $t->status === Transaction::STATUS_CANCELLED
            || $t->details->every(fn ($d) => $d->quantity === 0 || $d->isDone()) ? 1 : 0)->values();

        return view('tickets.index', [
            'station' => $station,
            'stationLabel' => $station === 'barista' ? 'Barista' : 'Kitchen',
            'tickets' => $tickets,
        ]);
    }

    public function updateStatus(Request $request, string $station, TransactionDetail $detail)
    {
        abort_unless(in_array($station, ['barista', 'kitchen'], true), 404);
        abort_unless(auth()->user()->can("view-{$station}-tickets"), 403);

        $detail->load('transaction');
        abort_unless(
            $detail->station === $station
                && $detail->quantity > 0 // removed lines stay cancelled
                && $detail->ticket_status !== TransactionDetail::TICKET_SERVED // already on the guest's table
                && $detail->transaction->created_at->gte(now()->subDay()) // same window as the board
                && in_array($detail->transaction?->status, [Transaction::STATUS_OPEN, Transaction::STATUS_PAID], true),
            404
        );

        $request->validate([
            'ticket_status' => 'required|in:' . implode(',', TransactionDetail::STATION_STATUSES),
        ]);

        $detail->update(['ticket_status' => $request->ticket_status]);

        // A small self-closing toast: a blocking "OK" dialog after every tap slows the
        // station down and covers the next ticket's button.
        return back()->with('toast', 'Status tiket diperbarui.');
    }

}
