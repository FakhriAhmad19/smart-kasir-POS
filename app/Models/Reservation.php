<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A table booked ahead with a deposit (DP).
 *
 * booked → seated (guest arrived) → completed (DP used on the bill)
 * booked/seated → cancelled (DP refunded or forfeited) | no_show (DP forfeited)
 */
class Reservation extends Model
{
    protected $table = 'app_reservations';

    public const STATUS_BOOKED = 'booked';
    public const STATUS_SEATED = 'seated';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_NO_SHOW = 'no_show';

    public const STATUSES = [
        self::STATUS_BOOKED => 'Dipesan',
        self::STATUS_SEATED => 'Datang',
        self::STATUS_COMPLETED => 'Selesai',
        self::STATUS_CANCELLED => 'Dibatalkan',
        self::STATUS_NO_SHOW => 'Tidak datang',
    ];

    public const DEPOSIT_HELD = 'held';
    public const DEPOSIT_APPLIED = 'applied';
    public const DEPOSIT_REFUNDED = 'refunded';
    public const DEPOSIT_FORFEITED = 'forfeited';

    public const DEPOSIT_STATUSES = [
        self::DEPOSIT_HELD => 'DP ditahan',
        self::DEPOSIT_APPLIED => 'DP dipakai',
        self::DEPOSIT_REFUNDED => 'DP dikembalikan',
        self::DEPOSIT_FORFEITED => 'DP hangus',
    ];

    /** A table is blocked this long around a reservation (no double booking). */
    public const SLOT_HOURS = 2;

    protected $fillable = [
        'code',
        'customer_name',
        'customer_phone',
        'party_size',
        'reserved_at',
        'app_table_id',
        'table_name',
        'notes',
        'status',
        'deposit_amount',
        'deposit_method',
        'deposit_status',
        'deposit_shift_id',
        'created_by',
        'seated_at',
        'seated_by',
        'app_transaction_id',
        'closed_at',
        'closed_by',
        'cancel_reason',
        'refund_method',
        'refund_shift_id',
    ];

    protected $casts = [
        'reserved_at' => 'datetime',
        'seated_at' => 'datetime',
        'closed_at' => 'datetime',
        'party_size' => 'integer',
        'deposit_amount' => 'decimal:2',
    ];

    public function table()
    {
        return $this->belongsTo(CafeTable::class, 'app_table_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class, 'app_transaction_id');
    }

    /** Booked or seated: still holds the table and the DP. */
    public function scopeActive($query)
    {
        return $query->whereIn('status', [self::STATUS_BOOKED, self::STATUS_SEATED]);
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::STATUS_BOOKED, self::STATUS_SEATED], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function depositLabel(): string
    {
        return self::DEPOSIT_STATUSES[$this->deposit_status] ?? $this->deposit_status;
    }

    public function depositMethodLabel(): string
    {
        return ['cash' => 'Tunai', 'qris' => 'QRIS'][$this->deposit_method] ?? (string) $this->deposit_method;
    }

    /**
     * Reservations shown on the table pickers (POS, waiter), keyed by table id:
     * booked ones from an hour late to three hours ahead, and today's seated
     * guests (a seated guest wins over a later booking on the same table).
     */
    public static function upcomingByTable(): \Illuminate\Support\Collection
    {
        return self::whereNotNull('app_table_id')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('status', self::STATUS_BOOKED)
                    ->whereBetween('reserved_at', [now()->subHour(), now()->addHours(3)]))
                // Guest already arrived but nothing ordered yet: the table is taken, not free.
                ->orWhere(fn ($q) => $q->where('status', self::STATUS_SEATED)
                    ->whereDate('reserved_at', today())))
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [self::STATUS_SEATED])
            ->orderBy('reserved_at')
            ->get()
            ->unique('app_table_id')
            ->keyBy('app_table_id');
    }
}
