<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Shift extends Model
{
    use HasFactory;

    protected $table = 'app_shifts';

    protected $fillable = [
        'app_user_id',
        'start_time',
        'end_time',
        'starting_cash',
        'total_cash_sales',
        'total_qris_sales',
        'deposit_cash_net',
        'deposit_qris_net',
        'expected_ending_cash',
        'actual_ending_cash',
        'cash_difference',
        'status',
        'notes',
    ];

    protected $casts = [
        'start_time' => 'datetime',
        'end_time' => 'datetime',
    ];

    /**
     * Money that went through this shift. Sales count only what the guest
     * paid at the till (a reservation DP was already counted when received);
     * reservation DP is counted net of refunds.
     *
     * @return array{cash_sales: float, qris_sales: float, deposit_cash: float, deposit_qris: float, expected_cash: float}
     */
    public function moneySummary(): array
    {
        $sales = fn (string $method) => (float) Transaction::paid()->where('app_shift_id', $this->id)
            ->where('payment_method', $method)
            ->selectRaw('COALESCE(SUM(final_amount - deposit_amount), 0) as total')
            ->value('total');

        $cashSales = $sales('cash');
        $qrisSales = $sales('qris');
        $deposit = \App\Services\ReservationService::shiftNet($this->id);

        return [
            'cash_sales' => $cashSales,
            'qris_sales' => $qrisSales,
            'deposit_cash' => $deposit['cash'],
            'deposit_qris' => $deposit['qris'],
            'expected_cash' => (float) $this->starting_cash + $cashSales + $deposit['cash'],
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'app_user_id');
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class, 'app_shift_id');
    }
}
