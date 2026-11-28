<?php

namespace App\Http\Controllers;

use App\Models\CafeTable;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CafeTableController extends Controller
{
    public function index()
    {
        $tables = CafeTable::withCount('transactions')->ordered()->get();
        $areas = $tables->pluck('area')->filter()->unique()->values();

        return view('tables.index', compact('tables', 'areas'));
    }

    public function store(Request $request)
    {
        $request->validate($this->rules());
        CafeTable::create($this->payload($request));

        return redirect()->route('tables.index')->with('success', 'Meja berhasil ditambahkan.');
    }

    /**
     * Quickly create a numbered range, e.g. "Meja 1" … "Meja 10".
     */
    public function bulkStore(Request $request)
    {
        $request->validate([
            'prefix' => 'required|string|max:40',
            'from' => 'required|integer|min:1|max:999',
            'to' => 'required|integer|gte:from|max:999',
            'area' => 'nullable|string|max:50',
            'capacity' => 'nullable|integer|min:1|max:50',
        ]);

        if ($request->to - $request->from >= 100) {
            return back()->withErrors(['to' => 'Maksimal 100 meja sekali tambah.']);
        }

        $created = 0;
        for ($n = (int) $request->from; $n <= (int) $request->to; $n++) {
            $table = CafeTable::firstOrCreate(
                ['name' => trim($request->prefix) . ' ' . $n],
                ['area' => $request->area, 'capacity' => $request->capacity, 'sort_order' => $n]
            );
            $created += $table->wasRecentlyCreated ? 1 : 0;
        }

        return redirect()->route('tables.index')->with('success', "{$created} meja berhasil ditambahkan.");
    }

    /** Printable QR cards that open the guest self-order page for each table. */
    public function qrSheet(Request $request)
    {
        $tables = CafeTable::where('is_active', true)
            ->when($request->filled('table'), fn ($q) => $q->whereKey($request->integer('table')))
            ->ordered()
            ->get();

        $writer = new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd()));
        $cards = $tables->map(fn ($t) => [
            'table' => $t,
            'url' => $t->orderUrl(),
            // Inline <svg> only: drop the XML declaration the writer prepends.
            'svg' => strstr($writer->writeString($t->orderUrl()), '<svg'),
        ]);

        return view('tables.qr', compact('cards'));
    }

    /** Issue a new QR link for a table; previously printed QR codes stop working. */
    public function regenerateQr(CafeTable $table)
    {
        $table->regenerateQrToken();

        return redirect()->route('tables.qr', ['table' => $table->id])
            ->with('success', "QR {$table->name} diperbarui. Cetak ulang dan ganti QR lama di meja.");
    }

    public function update(Request $request, CafeTable $table)
    {
        $request->validate($this->rules($table));
        $table->update($this->payload($request));

        return redirect()->route('tables.index')->with('success', 'Meja berhasil diperbarui.');
    }

    public function destroy(CafeTable $table)
    {
        // Transactions keep a snapshot of the table name, so history is safe;
        // still, deactivate instead of delete when the table has history.
        if ($table->transactions()->exists()) {
            $table->update(['is_active' => false]);

            return redirect()->route('tables.index')->with('success', 'Meja dinonaktifkan karena memiliki riwayat transaksi.');
        }

        $table->delete();

        return redirect()->route('tables.index')->with('success', 'Meja berhasil dihapus.');
    }

    private function rules(?CafeTable $table = null): array
    {
        return [
            'name' => ['required', 'string', 'max:50', Rule::unique('app_tables', 'name')->ignore($table?->id)],
            'area' => 'nullable|string|max:50',
            'capacity' => 'nullable|integer|min:1|max:50',
            'sort_order' => 'nullable|integer|min:0|max:9999',
        ];
    }

    private function payload(Request $request): array
    {
        return [
            'name' => trim($request->name),
            'area' => $request->filled('area') ? trim($request->area) : null,
            'capacity' => $request->capacity ?: null,
            'sort_order' => (int) ($request->sort_order ?? 0),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
