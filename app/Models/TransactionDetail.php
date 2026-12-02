<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TransactionDetail extends Model
{
    use HasFactory;

    protected $table = 'app_transaction_details';

    /** Cost price (HPP) is for owner/admin reports only; never serialise it to the cashier or guests. */
    protected $hidden = ['purchase_price'];

    protected $fillable = [
        'app_transaction_id',
        'app_product_id',
        'quantity',
        'voided_quantity',
        'purchase_price',
        'selling_price',
        'modifiers',
        'modifier_total',
        'notes',
        'station',
        'ticket_status',
        'voided_at',
        'voided_by',
        'void_reason',
        'subtotal',
    ];

    public const TICKET_PENDING = 'pending';
    public const TICKET_PREPARING = 'preparing';
    public const TICKET_READY = 'ready';
    /** Set by the waiter once the item is on the guest's table. */
    public const TICKET_SERVED = 'served';

    public const TICKET_STATUSES = [
        self::TICKET_PENDING => 'Menunggu',
        self::TICKET_PREPARING => 'Dikerjakan',
        self::TICKET_READY => 'Siap',
        self::TICKET_SERVED => 'Diantar',
    ];

    /** Statuses the kitchen/bar board may set; "served" belongs to the waiter. */
    public const STATION_STATUSES = [self::TICKET_PENDING, self::TICKET_PREPARING, self::TICKET_READY];

    /** Nothing left for the kitchen/bar to do on this line. */
    public function isDone(): bool
    {
        return in_array($this->ticket_status, [self::TICKET_READY, self::TICKET_SERVED], true);
    }

    protected $casts = [
        'purchase_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'modifiers' => 'array',
        'modifier_total' => 'decimal:2',
        'quantity' => 'integer',
        'voided_quantity' => 'integer',
        'voided_at' => 'datetime',
    ];

    public function transaction()
    {
        return $this->belongsTo(Transaction::class, 'app_transaction_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'app_product_id');
    }
}
