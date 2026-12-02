<?php

namespace App\Http\Controllers;

use App\Exceptions\OrderException;
use App\Models\CafeTable;
use App\Models\Reservation;
use App\Services\ReservationService;
use App\Support\SupervisorPin;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Table reservations with a mandatory deposit (DP). Cashiers and admins
 * record them; the owner can look but not change anything.
 */
class ReservationController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->canAny(['process-transaction', 'view-financial-reports']), 403);

        $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $date = $request->input('date', now()->toDateString());

        $reservations = Reservation::with(['creator:id,name', 'transaction:id,invoice_number'])
            ->whereDate('reserved_at', $date)
            ->orderBy('reserved_at')
            ->get();

        // Upcoming days at a glance, so a booking next week is not forgotten.
        $upcoming = Reservation::where('status', Reservation::STATUS_BOOKED)
            ->whereDate('reserved_at', '>', $date)
            ->orderBy('reserved_at')
            ->limit(10)
            ->get();

        return view('reservations.index', [
            'date' => $date,
            'reservations' => $reservations,
            'upcoming' => $upcoming,
            'heldDeposit' => (float) Reservation::active()->where('deposit_status', Reservation::DEPOSIT_HELD)->sum('deposit_amount'),
            'tables' => CafeTable::where('is_active', true)->ordered()->get(['id', 'name', 'area', 'capacity']),
            'canManage' => $request->user()->can('process-transaction'),
        ]);
    }

    public function store(Request $request, ReservationService $service)
    {
        $data = $this->validated($request, withDeposit: true);

        return $this->run(fn () => $service->create($data, auth()->id()), function (Reservation $r) {
            return redirect()->route('reservations.index', ['date' => $r->reserved_at->toDateString()])
                ->with('success', "Reservasi {$r->code} tersimpan. DP Rp" . number_format((float) $r->deposit_amount, 0, ',', '.') . ' masuk ke shift Anda.')
                ->with('print_reservation', $r->id);
        });
    }

    public function update(Request $request, Reservation $reservation, ReservationService $service)
    {
        $data = $this->validated($request, withDeposit: false);

        return $this->run(fn () => $service->update($reservation, $data), fn (Reservation $r) => redirect()
            ->route('reservations.index', ['date' => $r->reserved_at->toDateString()])
            ->with('success', "Reservasi {$r->code} diperbarui."));
    }

    public function seat(Reservation $reservation, ReservationService $service)
    {
        return $this->run(fn () => $service->seat($reservation, auth()->id()), fn (Reservation $r) => back()
            ->with('success', "{$r->customer_name} sudah datang di {$r->table_name}. DP Rp" . number_format((float) $r->deposit_amount, 0, ',', '.') . ' otomatis memotong bill meja ini saat dibayar di kasir.'));
    }

    public function noShow(Reservation $reservation, ReservationService $service)
    {
        return $this->run(fn () => $service->noShow($reservation, auth()->id()), fn (Reservation $r) => back()
            ->with('success', "Reservasi {$r->code} ditandai tidak datang. DP hangus dan dicatat sebagai pendapatan lain."));
    }

    public function cancel(Request $request, Reservation $reservation, ReservationService $service)
    {
        $request->validate([
            'reason' => 'required|string|min:3|max:255',
            'deposit_action' => 'required|in:refund,forfeit',
            'supervisor_pin' => 'nullable|required_if:deposit_action,refund|digits_between:4,8',
        ], [
            'reason.required' => 'Alasan pembatalan wajib diisi.',
            'reason.min' => 'Alasan pembatalan minimal 3 karakter.',
            'deposit_action.required' => 'Pilih DP dikembalikan atau hangus.',
            'supervisor_pin.required_if' => 'Pengembalian DP memerlukan PIN supervisor.',
            'supervisor_pin.digits_between' => 'PIN supervisor berupa 4–8 angka.',
        ]);

        $refund = $request->deposit_action === 'refund';
        if ($refund) {
            // Money leaves the drawer: same rule as refunds and voids.
            try {
                SupervisorPin::authorize($request->supervisor_pin);
            } catch (HttpException $e) {
                return back()->with('error', $e->getMessage());
            }
        }

        return $this->run(fn () => $service->cancel($reservation, auth()->id(), trim($request->reason), $refund), fn (Reservation $r) => back()
            ->with('success', $refund
                ? "Reservasi {$r->code} dibatalkan. Kembalikan DP Rp" . number_format((float) $r->deposit_amount, 0, ',', '.') . ($r->refund_method === 'cash' ? ' tunai dari laci.' : ' lewat transfer/QRIS.')
                : "Reservasi {$r->code} dibatalkan. DP hangus dan dicatat sebagai pendapatan lain."));
    }

    /** Printable DP proof for the guest. */
    public function receipt(Request $request, Reservation $reservation)
    {
        abort_unless($request->user()->canAny(['process-transaction', 'view-financial-reports']), 403);

        return view('reservations.receipt', ['reservation' => $reservation->load('creator:id,name')]);
    }

    // ------------------------------------------------------------------

    private function validated(Request $request, bool $withDeposit): array
    {
        $rules = [
            'customer_name' => 'required|string|max:100',
            'customer_phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9][0-9\s\-]{6,18}$/'],
            'party_size' => 'required|integer|min:1|max:100',
            'reserved_at' => 'required|date_format:Y-m-d\TH:i',
            'table_id' => ['required', 'integer', Rule::exists('app_tables', 'id')->where('is_active', true)],
            'notes' => 'nullable|string|max:255',
        ];
        if ($withDeposit) {
            $rules['deposit_amount'] = 'required|numeric|min:1000|max:100000000';
            $rules['deposit_method'] = 'required|in:cash,qris';
        }

        $data = $request->validate($rules, [
            'customer_name.required' => 'Nama pemesan wajib diisi.',
            'customer_phone.required' => 'No. HP pemesan wajib diisi.',
            'customer_phone.regex' => 'No. HP tidak valid. Contoh: 0812-3456-7890.',
            'party_size.required' => 'Jumlah orang wajib diisi.',
            'party_size.min' => 'Jumlah orang minimal 1.',
            'reserved_at.required' => 'Tanggal & jam reservasi wajib diisi.',
            'reserved_at.date_format' => 'Tanggal & jam reservasi tidak valid.',
            'table_id.required' => 'Pilih meja.',
            'table_id.exists' => 'Meja yang dipilih tidak tersedia.',
            'deposit_amount.required' => 'DP wajib diisi. Reservasi hanya bisa dibuat dengan DP.',
            'deposit_amount.min' => 'DP minimal Rp1.000.',
            'deposit_method.required' => 'Pilih metode pembayaran DP.',
        ]);

        $at = Carbon::createFromFormat('Y-m-d\TH:i', $data['reserved_at']);
        if ($at->lt(now()->subMinutes(15))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['reserved_at' => 'Jam reservasi sudah lewat. Pilih waktu yang akan datang.']);
        }
        $data['reserved_at'] = $at;
        $data['customer_name'] = trim($data['customer_name']);
        $data['customer_phone'] = trim($data['customer_phone']);
        $data['notes'] = isset($data['notes']) ? (trim($data['notes']) ?: null) : null;

        return $data;
    }

    private function run(callable $action, callable $onSuccess)
    {
        try {
            $reservation = $action();
        } catch (OrderException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return $onSuccess($reservation);
    }
}
