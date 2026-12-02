<?php

namespace App\Http\Controllers;

use App\Exceptions\OrderException;
use App\Models\CafeTable;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Services\MenuCatalog;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Orders placed at a table, either by a waiter or by the guest scanning the
 * table's QR code. Confirming sends the items straight to the kitchen/bar
 * tickets as an open bill; payment always happens later at the cashier.
 */
class TableOrderController extends Controller
{
    /** Waiter order screen: pick a table, build the order, confirm. */
    public function waiter(MenuCatalog $menu)
    {
        return view('orders.menu', $this->menuData($menu) + [
            'mode' => 'waiter',
            'tableBoard' => $this->tableBoard(),
            'deliveries' => $this->deliveries(),
            'fixedTable' => null,
            'submitUrl' => route('waiter.orders.store'),
        ]);
    }

    /** Live table map for the waiter screen (polled). */
    public function waiterTables()
    {
        return response()->json(['success' => true, 'tables' => $this->tableBoard(), 'deliveries' => $this->deliveries()]);
    }

    /** Waiter confirms that these ready items are on the guest's table. */
    public function waiterServe(Request $request)
    {
        $request->validate([
            'detail_ids' => 'required|array|min:1|max:100',
            'detail_ids.*' => 'integer',
        ], [
            'detail_ids.*' => 'Pilih item yang sudah diantar.',
        ]);

        $served = $this->deliverableItems()
            ->whereIn('id', $request->detail_ids)
            ->update(['ticket_status' => TransactionDetail::TICKET_SERVED]);

        return response()->json([
            'success' => true,
            'message' => $served ? "{$served} item ditandai sudah diantar." : 'Item sudah ditandai sebelumnya.',
            'tables' => $this->tableBoard(),
            'deliveries' => $this->deliveries(),
        ]);
    }

    /**
     * Ready dine-in items still waiting to be taken to their table, whether
     * the bill is still open or was paid at the cashier first.
     */
    private function deliverableItems()
    {
        return TransactionDetail::query()
            ->where('ticket_status', TransactionDetail::TICKET_READY)
            ->where('quantity', '>', 0)
            ->whereHas('transaction', fn ($q) => $q
                ->whereIn('status', [Transaction::STATUS_OPEN, Transaction::STATUS_PAID])
                ->whereNotNull('app_table_id')
                ->where('created_at', '>=', now()->subDay())); // same window as the kitchen/bar board
    }

    /** "Siap diantar" list for the waiter, grouped per table, oldest first. */
    private function deliveries(): array
    {
        return $this->deliverableItems()
            ->with(['transaction:id,table_name,customer_name,queue_number', 'product:id,name'])
            ->orderBy('updated_at')
            ->get()
            ->groupBy('app_transaction_id')
            ->map(function ($lines) {
                $bill = $lines->first()->transaction;

                return [
                    'table_name' => $bill->table_name,
                    'customer_name' => $bill->customer_name,
                    'queue_number' => $bill->queue_number,
                    'items' => $lines->map(fn ($d) => [
                        'id' => $d->id,
                        'name' => $d->product->name ?? 'Produk',
                        'quantity' => $d->quantity,
                        'station' => $d->station,
                        'options' => collect($d->modifiers)->pluck('option')->join(', '),
                        'notes' => $d->notes,
                    ])->values()->all(),
                ];
            })->values()->all();
    }

    /**
     * Every active table with the open bill on it, if any: who is seated,
     * what has been ordered and how far the kitchen/bar are with it.
     */
    private function tableBoard(): array
    {
        $bills = Transaction::open()
            ->whereNotNull('app_table_id')
            ->with(['details' => fn ($q) => $q->where('quantity', '>', 0)->orderBy('id')->with('product:id,name')])
            ->get()
            ->keyBy('app_table_id');

        $reservations = \App\Models\Reservation::upcomingByTable();

        return CafeTable::where('is_active', true)->ordered()->get(['id', 'name', 'area', 'capacity'])
            ->map(function (CafeTable $table) use ($bills, $reservations) {
                $bill = $bills->get($table->id);
                $reservation = $reservations->get($table->id);

                return [
                    'id' => $table->id,
                    'name' => $table->name,
                    'area' => $table->area ?: 'Lainnya',
                    'capacity' => $table->capacity,
                    'bill' => $bill ? $this->billSummary($bill) : null,
                    // Booked guest due soon (keep the table free) or already seated.
                    'reservation' => $reservation ? [
                        'seated' => $reservation->status === \App\Models\Reservation::STATUS_SEATED,
                        'time' => $reservation->reserved_at->format('H:i'),
                        'name' => $reservation->customer_name,
                        'party_size' => $reservation->party_size,
                    ] : null,
                ];
            })->values()->all();
    }

    /** Who is seated, what was ordered and where each item is at the stations. */
    private function billSummary(Transaction $bill): array
    {
        return [
            'invoice_number' => $bill->invoice_number,
            'queue_number' => $bill->queue_number,
            'customer_name' => $bill->customer_name,
            'source' => $bill->sourceLabel(),
            'paid' => $bill->status === Transaction::STATUS_PAID,
            'total' => (float) $bill->total_amount,
            'opened_at' => $bill->created_at->format('H:i'),
            'notes' => $bill->notes,
            'items' => $bill->details->map(fn ($d) => [
                'name' => $d->product->name ?? 'Produk',
                'quantity' => $d->quantity,
                'station' => $d->station,
                'status' => $d->ticket_status,
                'options' => collect($d->modifiers)->pluck('option')->join(', '),
                'notes' => $d->notes,
            ])->values()->all(),
        ];
    }

    public function waiterStore(Request $request, OrderService $orders)
    {
        $request->validate($this->rules() + [
            'table_id' => ['required', 'integer', Rule::exists('app_tables', 'id')->where('is_active', true)],
        ], $this->messages() + [
            'table_id.required' => 'Pilih meja terlebih dahulu.',
            'table_id.*' => 'Meja yang dipilih tidak tersedia.',
        ]);

        $table = CafeTable::findOrFail($request->table_id);

        return $this->place($request, $orders, $table, auth()->id(), 'waiter');
    }

    /** Guest self-order page reached by scanning the table's QR code. */
    public function guest(string $token, MenuCatalog $menu)
    {
        $table = $this->tableForToken($token);

        return view('orders.menu', $this->menuData($menu) + [
            'mode' => 'guest',
            'tableBoard' => [],
            'deliveries' => [],
            'fixedTable' => $table,
            'submitUrl' => route('table-order.store', $token),
        ]);
    }

    /**
     * Order progress for the guest at this table (polled by the QR page).
     * Shows the table's open bill, or a bill paid in the last 2 hours whose
     * food/drinks are still being prepared, so a guest who paid first can
     * keep watching. Once everything is served the next guest sees nothing.
     */
    public function guestStatus(string $token)
    {
        $table = $this->tableForToken($token);
        $withItems = ['details' => fn ($q) => $q->where('quantity', '>', 0)->orderBy('id')->with('product:id,name')];

        $bill = Transaction::open()->where('app_table_id', $table->id)->with($withItems)->latest('id')->first()
            ?? Transaction::paid()->where('app_table_id', $table->id)->where('paid_at', '>=', now()->subHours(2))
                ->with($withItems)->latest('id')->get()
                ->first(fn ($t) => $t->details->contains(fn ($d) => ! $d->isDone()));

        $summary = $bill ? $this->billSummary($bill) : null;
        if ($summary) {
            unset($summary['invoice_number'], $summary['source']);
            if ($summary['paid']) {
                // A paid bill may belong to the previous guest at this table.
                unset($summary['customer_name'], $summary['notes']);
            }
        }

        return response()->json(['success' => true, 'table' => $table->name, 'order' => $summary]);
    }

    public function guestStore(Request $request, string $token, OrderService $orders)
    {
        $table = $this->tableForToken($token);
        $request->validate(['customer_name' => 'required|string|max:100'] + $this->rules(), $this->messages());

        return $this->place($request, $orders, $table, null, 'qr');
    }

    // ------------------------------------------------------------------

    private function place(Request $request, OrderService $orders, CafeTable $table, ?int $userId, string $source)
    {
        $name = $request->filled('customer_name') ? trim($request->customer_name) : null;
        $notes = $request->filled('notes') ? trim($request->notes) : null;

        try {
            $bill = $orders->placeTableOrder($table, $request->items, $name, $userId, $source, $notes);
        } catch (OrderException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Illuminate\Database\QueryException $e) {
            Log::error('Table order failed', ['table_id' => $table->id, 'source' => $source, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Pesanan gagal dikirim karena gangguan sistem. Silakan coba lagi.',
            ], 422);
        }

        $bill->refresh();

        return response()->json([
            'success' => true,
            'message' => 'Pesanan dikirim ke dapur & bar. Pembayaran dilakukan di kasir.',
            'order' => [
                // The invoice number is internal; guests only need their queue number.
                'invoice_number' => $source === 'qr' ? null : $bill->invoice_number,
                'queue_number' => $bill->queue_number,
                'table_name' => $bill->table_name,
                'total_amount' => (float) $bill->total_amount,
            ],
        ]);
    }

    /** Indonesian messages: these endpoints are used by guests and waiters on their phones. */
    private function messages(): array
    {
        return [
            'items.required' => 'Pilih minimal satu menu.',
            'items.array' => 'Daftar pesanan tidak valid. Muat ulang halaman.',
            'items.min' => 'Pilih minimal satu menu.',
            'items.max' => 'Maksimal 50 baris menu dalam satu pesanan.',
            'items.*.id.*' => 'Ada menu yang tidak dikenal. Muat ulang halaman.',
            'items.*.quantity.required' => 'Jumlah menu wajib diisi.',
            'items.*.quantity.integer' => 'Jumlah menu harus berupa angka bulat.',
            'items.*.quantity.min' => 'Jumlah menu minimal 1.',
            'items.*.quantity.max' => 'Jumlah satu menu maksimal 50.',
            'items.*.modifier_option_ids.*' => 'Pilihan varian tidak valid. Muat ulang halaman.',
            'items.*.modifier_option_ids.*.*' => 'Pilihan varian tidak valid. Muat ulang halaman.',
            'items.*.notes.*' => 'Catatan menu maksimal 255 karakter.',
            'customer_name.required' => 'Isi nama Anda agar pesanan mudah dikenali.',
            'customer_name.string' => 'Nama tidak valid.',
            'customer_name.max' => 'Nama maksimal 100 karakter.',
            'notes.*' => 'Catatan pesanan maksimal 255 karakter.',
        ];
    }

    private function rules(): array
    {
        // Left-hand keys win with `+`, so the tighter limits come first.
        return [
            'items' => 'required|array|min:1|max:50',
            'items.*.quantity' => 'required|integer|min:1|max:50',
            'customer_name' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:255',
        ] + MenuCatalog::itemRules();
    }

    private function menuData(MenuCatalog $menu): array
    {
        $products = $menu->products();

        return [
            'categories' => Category::orderBy('name')->get(['id', 'name'])
                ->filter(fn ($c) => $products->contains('app_category_id', $c->id))->values(),
            'products' => $products,
            'productModifiers' => $menu->modifiers($products),
        ];
    }

    private function tableForToken(string $token): CafeTable
    {
        $table = CafeTable::where('qr_token', $token)->where('is_active', true)->first();

        // The column collation is case/space-insensitive, so require an exact
        // match: otherwise "ABC", "abc" and "abc " would all open the same table
        // while each getting a fresh rate-limit bucket.
        if (! $table || ! hash_equals((string) $table->qr_token, $token)) {
            abort(404, 'QR meja tidak dikenali atau meja sedang tidak dipakai. Scan ulang QR di meja Anda atau panggil waiter.');
        }

        return $table;
    }
}
