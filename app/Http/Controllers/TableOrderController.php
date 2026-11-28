<?php

namespace App\Http\Controllers;

use App\Exceptions\OrderException;
use App\Models\CafeTable;
use App\Models\Category;
use App\Models\Transaction;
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
        $tables = CafeTable::where('is_active', true)->ordered()->get(['id', 'name', 'area']);
        $occupied = Transaction::open()->whereNotNull('app_table_id')->pluck('app_table_id')->all();

        return view('orders.menu', $this->menuData($menu) + [
            'mode' => 'waiter',
            'tables' => $tables,
            'occupied' => $occupied,
            'fixedTable' => null,
            'submitUrl' => route('waiter.orders.store'),
        ]);
    }

    public function waiterStore(Request $request, OrderService $orders)
    {
        $request->validate($this->rules() + [
            'table_id' => ['required', 'integer', Rule::exists('app_tables', 'id')->where('is_active', true)],
        ], ['table_id.required' => 'Pilih meja terlebih dahulu.']);

        $table = CafeTable::findOrFail($request->table_id);

        return $this->place($request, $orders, $table, auth()->id(), 'waiter');
    }

    /** Guest self-order page reached by scanning the table's QR code. */
    public function guest(string $token, MenuCatalog $menu)
    {
        $table = $this->tableForToken($token);

        return view('orders.menu', $this->menuData($menu) + [
            'mode' => 'guest',
            'tables' => collect(),
            'occupied' => [],
            'fixedTable' => $table,
            'submitUrl' => route('table-order.store', $token),
        ]);
    }

    public function guestStore(Request $request, string $token, OrderService $orders)
    {
        $table = $this->tableForToken($token);
        $request->validate(['customer_name' => 'required|string|max:100'] + $this->rules(), [
            'customer_name.required' => 'Isi nama Anda agar pesanan mudah dikenali.',
        ]);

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
                'invoice_number' => $bill->invoice_number,
                'queue_number' => $bill->queue_number,
                'table_name' => $bill->table_name,
                'total_amount' => (float) $bill->total_amount,
            ],
        ]);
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
        return CafeTable::where('qr_token', $token)->where('is_active', true)->firstOrFail();
    }
}
