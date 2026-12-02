<?php

namespace App\Services;

use App\Exceptions\OrderException;
use App\Models\CafeTable;
use App\Models\Reservation;
use App\Models\Shift;
use Illuminate\Support\Facades\DB;

/**
 * Reservation life cycle and the deposit (DP) money it moves:
 *  - DP in: counted in the drawer / QRIS of the shift that took it.
 *  - DP used: deducted from the guest's bill when it is paid (OrderService).
 *  - DP refunded: paid out from the refunding cashier's shift.
 *  - DP forfeited: kept as other income (cancellation or no-show).
 */
class ReservationService
{
    public function create(array $data, int $userId): Reservation
    {
        return DB::transaction(function () use ($data, $userId) {
            $table = $this->lockTable((int) $data['table_id']);
            $this->ensureSlotFree($table, $data['reserved_at']);

            return Reservation::create([
                'code' => $this->nextCode(),
                'customer_name' => $data['customer_name'],
                'customer_phone' => $data['customer_phone'],
                'party_size' => $data['party_size'],
                'reserved_at' => $data['reserved_at'],
                'app_table_id' => $table->id,
                'table_name' => $table->name,
                'notes' => $data['notes'] ?? null,
                'status' => Reservation::STATUS_BOOKED,
                'deposit_amount' => $data['deposit_amount'],
                'deposit_method' => $data['deposit_method'],
                'deposit_status' => Reservation::DEPOSIT_HELD,
                'deposit_shift_id' => $this->openShift($userId)->id,
                'created_by' => $userId,
            ]);
        });
    }

    /** Reschedule / move table / change guest details. The DP is not changed here. */
    public function update(Reservation $reservation, array $data): Reservation
    {
        return DB::transaction(function () use ($reservation, $data) {
            $reservation = $this->lockReservation($reservation, [Reservation::STATUS_BOOKED]);
            $table = $this->lockTable((int) $data['table_id']);
            $this->ensureSlotFree($table, $data['reserved_at'], $reservation->id);

            $reservation->update([
                'customer_name' => $data['customer_name'],
                'customer_phone' => $data['customer_phone'],
                'party_size' => $data['party_size'],
                'reserved_at' => $data['reserved_at'],
                'app_table_id' => $table->id,
                'table_name' => $table->name,
                'notes' => $data['notes'] ?? null,
            ]);

            return $reservation;
        });
    }

    /** The guest has arrived; their DP will be deducted when the table's bill is paid. */
    public function seat(Reservation $reservation, int $userId): Reservation
    {
        return DB::transaction(function () use ($reservation, $userId) {
            $reservation = $this->lockReservation($reservation, [Reservation::STATUS_BOOKED]);
            if (! $reservation->app_table_id) {
                throw new OrderException('Meja reservasi ini sudah dihapus. Ubah reservasi dan pilih meja lain dulu.');
            }
            $other = Reservation::where('status', Reservation::STATUS_SEATED)
                ->where('app_table_id', $reservation->app_table_id)
                ->where('id', '!=', $reservation->id)
                ->first();
            if ($other) {
                throw new OrderException("{$reservation->table_name} masih dipakai tamu reservasi {$other->customer_name} ({$other->code}). Selesaikan pembayaran atau batalkan reservasi itu dulu.");
            }

            $reservation->update([
                'status' => Reservation::STATUS_SEATED,
                'seated_at' => now(),
                'seated_by' => $userId,
            ]);

            return $reservation;
        });
    }

    /**
     * Cancel and either refund or forfeit the DP. A refund comes out of the
     * acting user's open shift (cash from the drawer, QRIS sent back by hand).
     */
    public function cancel(Reservation $reservation, int $userId, string $reason, bool $refund): Reservation
    {
        return DB::transaction(function () use ($reservation, $userId, $reason, $refund) {
            $reservation = $this->lockReservation($reservation, [Reservation::STATUS_BOOKED, Reservation::STATUS_SEATED]);

            $reservation->update([
                'status' => Reservation::STATUS_CANCELLED,
                'deposit_status' => $refund ? Reservation::DEPOSIT_REFUNDED : Reservation::DEPOSIT_FORFEITED,
                'closed_at' => now(),
                'closed_by' => $userId,
                'cancel_reason' => $reason,
                'refund_method' => $refund ? $reservation->deposit_method : null,
                'refund_shift_id' => $refund ? $this->openShift($userId)->id : null,
            ]);

            return $reservation;
        });
    }

    /** The guest never came: the DP is forfeited. */
    public function noShow(Reservation $reservation, int $userId): Reservation
    {
        return DB::transaction(function () use ($reservation, $userId) {
            $reservation = $this->lockReservation($reservation, [Reservation::STATUS_BOOKED]);
            if ($reservation->reserved_at->isFuture()) {
                throw new OrderException('Tandai "Tidak datang" setelah jam reservasi lewat. Untuk membatalkan lebih awal, gunakan Batalkan.');
            }

            $reservation->update([
                'status' => Reservation::STATUS_NO_SHOW,
                'deposit_status' => Reservation::DEPOSIT_FORFEITED,
                'closed_at' => now(),
                'closed_by' => $userId,
            ]);

            return $reservation;
        });
    }

    /**
     * DP waiting to be used on this table's bill (guest marked as arrived),
     * locked for the caller's transaction.
     */
    public static function heldForTable(?int $tableId, bool $lock = false): ?Reservation
    {
        if (! $tableId) {
            return null;
        }

        return Reservation::where('app_table_id', $tableId)
            ->where('status', Reservation::STATUS_SEATED)
            ->where('deposit_status', Reservation::DEPOSIT_HELD)
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->first();
    }

    /**
     * Reservation DP that moved through a shift: received minus refunded,
     * per method. Used by shift close and the shift report.
     *
     * @return array{cash: float, qris: float}
     */
    public static function shiftNet(int $shiftId): array
    {
        $net = [];
        foreach (['cash', 'qris'] as $method) {
            $in = (float) Reservation::where('deposit_shift_id', $shiftId)->where('deposit_method', $method)->sum('deposit_amount');
            $out = (float) Reservation::where('refund_shift_id', $shiftId)->where('refund_method', $method)->sum('deposit_amount');
            $net[$method] = $in - $out;
        }

        return $net;
    }

    // ------------------------------------------------------------------

    private function lockReservation(Reservation $reservation, array $allowed): Reservation
    {
        $locked = Reservation::whereKey($reservation->id)->lockForUpdate()->first();
        if (! $locked || ! in_array($locked->status, $allowed, true)) {
            throw new OrderException('Status reservasi sudah berubah. Muat ulang halaman.');
        }

        return $locked;
    }

    private function lockTable(int $tableId): CafeTable
    {
        $table = CafeTable::whereKey($tableId)->where('is_active', true)->lockForUpdate()->first();
        if (! $table) {
            throw new OrderException('Meja yang dipilih tidak tersedia.');
        }

        return $table;
    }

    private function ensureSlotFree(CafeTable $table, $reservedAt, ?int $ignoreId = null): void
    {
        $at = \Illuminate\Support\Carbon::parse($reservedAt);
        $clash = Reservation::active()
            ->where('app_table_id', $table->id)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('reserved_at', '>', $at->copy()->subHours(Reservation::SLOT_HOURS))
            ->where('reserved_at', '<', $at->copy()->addHours(Reservation::SLOT_HOURS))
            ->first();

        if ($clash) {
            throw new OrderException("{$table->name} sudah direservasi {$clash->customer_name} jam {$clash->reserved_at->format('H:i')} ({$clash->reserved_at->format('d/m')}). Pilih jam atau meja lain.");
        }
    }

    private function openShift(int $userId): Shift
    {
        $shift = Shift::where('app_user_id', $userId)->where('status', 'open')->first();
        if (! $shift) {
            throw new OrderException('Buka shift kasir terlebih dahulu: uang DP harus tercatat di laci shift Anda.');
        }

        return $shift;
    }

    private function nextCode(): string
    {
        $prefix = 'RSV-' . now()->format('ymd') . '-';
        $last = Reservation::where('code', 'like', $prefix . '%')->lockForUpdate()->orderByDesc('code')->value('code');
        $seq = $last ? ((int) substr($last, -3)) + 1 : 1;

        return $prefix . str_pad($seq, 3, '0', STR_PAD_LEFT);
    }
}
