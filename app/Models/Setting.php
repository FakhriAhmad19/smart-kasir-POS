<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use HasFactory;

    protected $table = 'app_settings';

    protected $fillable = [
        'key',
        'value',
    ];

    public static function get(string $key, ?string $default = null): ?string
    {
        $setting = static::where('key', $key)->first();
        return $setting ? $setting->value : $default;
    }

    public static function set(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /**
     * Public URL of the store logo uploaded by the owner, or null when none is set.
     * Used for the sidebar/login brand mark and the browser tab icon.
     */
    public static function logoUrl(): ?string
    {
        $path = static::get('store_logo');

        return $path ? asset('storage/' . $path) : null;
    }
}
