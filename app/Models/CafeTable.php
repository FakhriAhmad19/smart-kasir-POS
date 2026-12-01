<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A physical table in the cafe. Named CafeTable because "Table" clashes
 * with too many framework concepts.
 */
class CafeTable extends Model
{
    protected $table = 'app_tables';

    protected $fillable = [
        'name',
        'qr_token',
        'area',
        'capacity',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'capacity' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected $hidden = ['qr_token'];

    protected static function booted(): void
    {
        static::creating(function (CafeTable $table) {
            $table->qr_token = $table->qr_token ?: Str::random(32);
        });
    }

    /** Public self-order page a guest reaches by scanning the table's QR. */
    public function orderUrl(): string
    {
        return route('table-order.show', $this->qr_token);
    }

    public function regenerateQrToken(): void
    {
        $this->update(['qr_token' => Str::random(32)]);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class, 'app_table_id');
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('area')->orderBy('name');
    }
}
