<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasRoles;

    protected $table = 'app_users';

    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class, 'app_user_id');
    }

    /** First page this user may open: staff without the dashboard land on their own screen. */
    public function homeUrl(): string
    {
        return match (true) {
            $this->can('view-dashboard') => route('dashboard'),
            $this->can('take-orders') => route('waiter.index'),
            $this->can('view-barista-tickets') => route('tickets.index', 'barista'),
            $this->can('view-kitchen-tickets') => route('tickets.index', 'kitchen'),
            default => route('profile.edit'),
        };
    }

    /**
     * Sign this user out everywhere (database sessions and "remember me"),
     * optionally keeping one session, e.g. the one changing its own password.
     */
    public function revokeSessions(?string $exceptSessionId = null): void
    {
        \Illuminate\Support\Facades\DB::table(config('session.table'))
            ->where('user_id', $this->id)
            ->when($exceptSessionId, fn ($q) => $q->where('id', '!=', $exceptSessionId))
            ->delete();

        $this->forceFill(['remember_token' => \Illuminate\Support\Str::random(60)])->saveQuietly();
    }
}
