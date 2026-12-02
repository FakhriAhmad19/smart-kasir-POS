<?php

namespace App\Http\Controllers;

use App\Exceptions\OrderException;
use App\Exceptions\SupervisorPinRequired;
use App\Models\CafeTable;
use App\Models\Category;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Services\MenuCatalog;
use App\Services\OrderService;
use App\Support\SupervisorPin;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PosController extends Controller
{
    public function __construct()
    {
        // Shift enforcement moved to named route middleware `ensure.shift.open`.
    }
    public function index(MenuCatalog $menu)
    {
        $categories = Category::orderBy('name')->get();
        $products = $menu->products();
        $productModifiers = $menu->modifiers($products);
        $tables = CafeTable::where('is_active', true)->ordered()->get(['id', 'name', 'area', 'capacity']);

        $reservations = \App\Models\Reservation::upcomingByTable();

        return view('pos.index', compact('categories', 'products', 'productModifiers', 'tables', 'reservations'));
    }

    public function search(Request $request)
    {
        $request->validate([
            'keyword' => 'nullable|string|max:100',
            'category_id' => 'nullable|integer',
        ]);
        $query = Product::with('category')->where('is_active', true)->where('is_raw_material', false);

        if ($request->filled('keyword')) {
            $keyword = trim($request->keyword);
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")
                  ->orWhere('sku', '=', $keyword)
                  ->orWhere('barcode', '=', $keyword)
                  ->orWhere('sku', 'like', "%{$keyword}%");
            });
        }

        if ($request->filled('category_id')) {
            $query->where('app_category_id', $request->category_id);
        }

        // purchase_price (HPP) is hidden on the model, so it never reaches the cashier.
        $products = $query->take(30)->get();

        return response()->json([
            'success' => true,
            'products' => $products
        ]);
    }

    /**
     * Lightweight endpoint returning current stock for all active products.
     * Polled by the POS screen so the remaining-stock figures stay live
     * (e.g. after this cashier's sale or a concurrent sale on another device).
     */
    public function stocks()
    {
        $stocks = Product::where('is_active', true)->where('is_raw_material', false)->get(['id', 'stock', 'min_stock']);

        return response()->json([
            'success' => true,
            'stocks' => $stocks,
        ]);
    }

    /** Pay-now checkout (bayar di depan). */
    public function checkout(Request $request, OrderService $orders)
    {
        $request->validate(
            $this->itemRules() + $this->orderInfoRules() + $this->paymentRules(),
            $this->messages()
        );

        return $this->respond(fn () => $orders->create(
            $request->items,
            $this->orderInfo($request),
            $this->payment($request),
            auth()->id(),
            $request->notes ?? null,
        ), 'Transaksi berhasil diproses!', withReceipt: true);
    }

    /** List open bills (also used to show which tables are occupied). */
    public function openBills()
    {
        $bills = Transaction::open()
            ->withCount('details')
            // Portions, not lines: "2× Ayam" is 2 items, as on the waiter and guest screens.
            ->withSum('details as item_count', 'quantity')
            ->orderBy('created_at')
            ->get(['id', 'invoice_number', 'order_type', 'source', 'app_table_id', 'table_name', 'customer_name', 'queue_number', 'total_amount', 'created_at']);

        return response()->json(['success' => true, 'bills' => $bills]);
    }

    public function showBill(Transaction $bill)
    {
        abort_unless($bill->isOpen(), 404);

        $reservation = \App\Services\ReservationService::heldForTable($bill->app_table_id);

        return response()->json([
            'success' => true,
            // Removed lines stay for the audit trail but are not payable.
            'bill' => $bill->load([
                'details' => fn ($q) => $q->where('quantity', '>', 0)->with('product:id,name,image'),
                'opener:id,name',
            ]),
            // DP the guest already paid; deducted from this bill's payment.
            'reservation' => $reservation ? [
                'id' => $reservation->id,
                'code' => $reservation->code,
                'customer_name' => $reservation->customer_name,
                'deposit_amount' => (float) $reservation->deposit_amount,
            ] : null,
        ]);
    }

    /** Save the cart as a new open bill (bayar nanti). */
    public function storeBill(Request $request, OrderService $orders)
    {
        $request->validate($this->itemRules() + $this->orderInfoRules(), $this->messages());

        $info = $this->orderInfo($request);
        if ($info['order_type'] !== 'dine_in' && ! $info['customer_name']) {
            throw ValidationException::withMessages([
                'customer_name' => 'Isi nama pelanggan agar bill take away mudah dikenali.',
            ]);
        }

        return $this->respond(
            fn () => $orders->create($request->items, $info, null, auth()->id(), $request->notes ?? null),
            'Bill berhasil dibuka.'
        );
    }

    public function addBillItems(Request $request, Transaction $bill, OrderService $orders)
    {
        $request->validate($this->itemRules(), $this->messages());

        return $this->respond(fn () => $orders->addItems($bill, $request->items), 'Pesanan ditambahkan ke bill.');
    }

    public function payBill(Request $request, Transaction $bill, OrderService $orders)
    {
        $request->validate($this->paymentRules() + [
            'lines' => 'nullable|array|min:1',
            'lines.*.detail_id' => 'required|integer',
            'lines.*.quantity' => 'required|integer|min:0',
        ], $this->messages());

        $lines = $request->has('lines')
            ? collect($request->lines)->map(fn ($l) => ['detail_id' => (int) $l['detail_id'], 'quantity' => (int) $l['quantity']])->all()
            : null;

        return $this->respond(
            fn () => $orders->pay($bill, $this->payment($request), auth()->id(), $lines),
            'Pembayaran berhasil!',
            withReceipt: true
        );
    }

    public function cancelBill(Request $request, Transaction $bill, OrderService $orders)
    {
        $request->validate([
            'reason' => 'required|string|min:3|max:255',
            'supervisor_pin' => 'required|digits_between:4,8',
        ], $this->pinMessages() + [
            'reason.required' => 'Alasan pembatalan wajib diisi.',
        ]);
        SupervisorPin::authorize($request->supervisor_pin);

        return $this->respond(
            fn () => $orders->cancel($bill, auth()->id(), trim($request->reason)),
            'Bill dibatalkan dan stok dikembalikan.'
        );
    }

    /** Remove (part of) one line from an open bill; needs the supervisor PIN. */
    public function removeBillItem(Request $request, Transaction $bill, TransactionDetail $detail, OrderService $orders)
    {
        $request->validate([
            'quantity' => 'required|integer|min:1',
            'reason' => 'required|string|min:3|max:255',
            'supervisor_pin' => 'required|digits_between:4,8',
        ], $this->pinMessages() + [
            'reason.required' => 'Alasan penghapusan wajib diisi.',
        ]);
        SupervisorPin::authorize($request->supervisor_pin);

        return $this->respond(
            fn () => $orders->removeBillItem($bill, $detail, (int) $request->quantity, auth()->id(), trim($request->reason)),
            'Item dihapus dari bill dan stok dikembalikan.'
        );
    }

    // ------------------------------------------------------------------

    private function pinMessages(): array
    {
        return [
            'supervisor_pin.required' => 'Masukkan PIN supervisor.',
            'supervisor_pin.digits_between' => 'PIN supervisor berupa 4–8 angka.',
        ];
    }

    private function respond(callable $action, string $message, bool $withReceipt = false)
    {
        try {
            $trx = $action();
        } catch (OrderException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'needs_supervisor_pin' => $e instanceof SupervisorPinRequired,
            ], 422);
        } catch (\Illuminate\Database\QueryException $e) {
            // Log the real SQL error so genuine failures are diagnosable
            // instead of hidden behind the generic user-facing message.
            \Illuminate\Support\Facades\Log::error('POS order failed', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Transaksi gagal disimpan karena gangguan sistem. Silakan coba lagi.',
            ], 422);
        }

        $trx->refresh()->load(['details.product', 'user']);
        $payload = ['success' => true, 'message' => $message, 'transaction' => $trx];
        if ($withReceipt) {
            $payload['receipt_html'] = view('pos.receipt_content', ['transaction' => $trx, 'is_modal' => true])->render();
        }

        return response()->json($payload);
    }

    private function itemRules(): array
    {
        return MenuCatalog::itemRules();
    }

    private function orderInfoRules(): array
    {
        return [
            // Older clients that send no order info are treated as take-away.
            'order_type' => 'nullable|in:' . implode(',', array_keys(Transaction::ORDER_TYPES)),
            'table_id' => [
                'nullable',
                'required_if:order_type,dine_in',
                'integer',
                Rule::exists('app_tables', 'id')->where('is_active', true),
            ],
            'customer_name' => 'nullable|string|max:100',
        ];
    }

    private function paymentRules(): array
    {
        return [
            'payment_method' => 'required|in:cash,qris',
            'discount_amount' => 'nullable|numeric|min:0',
            'paid_amount' => 'required|numeric|min:0',
            'supervisor_pin' => 'nullable|digits_between:4,8',
            'reservation_id' => 'nullable|integer',
        ];
    }

    private function messages(): array
    {
        return [
            'table_id.required_if' => 'Pesanan dine-in wajib memilih meja.',
            'table_id.exists' => 'Meja yang dipilih tidak tersedia.',
        ];
    }

    private function orderInfo(Request $request): array
    {
        $orderType = $request->order_type ?: 'take_away';
        $table = $orderType === 'dine_in' ? CafeTable::find($request->table_id) : null;

        return [
            'order_type' => $orderType,
            'app_table_id' => $table?->id,
            'table_name' => $table?->name,
            'customer_name' => $request->filled('customer_name') ? trim($request->customer_name) : null,
        ];
    }

    private function payment(Request $request): array
    {
        // A PIN sent with the payment approves a large discount.
        if ($request->filled('supervisor_pin')) {
            SupervisorPin::authorize($request->supervisor_pin);
        }

        return [
            'supervisor_approved' => $request->filled('supervisor_pin'),
            'method' => $request->payment_method,
            'discount' => (float) ($request->discount_amount ?? 0),
            'paid_amount' => (float) $request->paid_amount,
            'reservation_id' => $request->integer('reservation_id') ?: null,
        ];
    }

    public function showReceipt(Transaction $transaction)
    {
        $this->authorizeReceipt($transaction);

        $transaction->load(['details.product', 'user']);
        return view('pos.receipt_content', compact('transaction'));
    }

    /** The receipt as a PDF sized to a 58mm or 80mm thermal roll. */
    public function downloadReceipt(Request $request, Transaction $transaction)
    {
        $this->authorizeReceipt($transaction);
        $transaction->load(['details.product', 'user', 'opener']);

        $wide = $request->query('paper') === '80';
        $width = ($wide ? 80 : 58) * 72 / 25.4; // mm → pt
        $view = view('pos.receipt_pdf', ['transaction' => $transaction, 'fontSize' => $wide ? 9 : 8])->render();

        // Render once on a very long page to measure the content, then
        // again on a page exactly that tall so the PDF has no blank tail.
        $height = 0.0;
        $measure = Pdf::loadHTML($view)->setPaper([0, 0, $width, 5000]);
        $measure->getDomPDF()->setCallbacks([[
            'event' => 'end_frame',
            'f' => function ($frame) use (&$height) {
                if ($frame->get_node()->nodeName === 'body') {
                    $height = max($height, (float) $frame->get_margin_height());
                }
            },
        ]]);
        $measure->render();

        $filename = 'Struk-' . str_replace(['/', '\\'], '-', $transaction->invoice_number) . '.pdf';

        return Pdf::loadHTML($view)
            ->setPaper([0, 0, $width, max(200, $height + 24)])
            ->download($filename);
    }

    private function authorizeReceipt(Transaction $transaction): void
    {
        // Prevent IDOR: only the cashier who owns the transaction, or a user
        // allowed to view financial reports (owner/admin), may view the receipt.
        // Open bills can be printed by any cashier (shared tables).
        $user = auth()->user();
        abort_unless($user->canAny(['process-transaction', 'view-financial-reports']), 403);

        if (! $transaction->isOpen()
            && $transaction->app_user_id !== auth()->id()
            && $transaction->opened_by !== auth()->id()
            && ! auth()->user()->can('view-financial-reports')) {
            abort(403);
        }
    }
}
