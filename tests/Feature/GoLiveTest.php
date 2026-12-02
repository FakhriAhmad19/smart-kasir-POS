<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GoLiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Orang Asing',
            'email' => 'asing@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertNotFound();

        $this->assertDatabaseMissing('app_users', ['email' => 'asing@example.com']);
    }

    public function test_demo_login_shortcuts_are_hidden_outside_local(): void
    {
        $this->assertFalse(app()->isLocal());

        $this->get('/login')->assertOk()
            ->assertDontSee('Akun demo')
            ->assertDontSee('owner@smartkasir.com');
    }

    public function test_app_runs_on_jakarta_time(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertSame('Asia/Jakarta', now()->getTimezone()->getName());
    }

    public function test_production_seed_creates_only_owner_without_known_password(): void
    {
        $this->app['env'] = 'production';
        config(['smartkasir.owner.email' => 'pemilik@kafe.test', 'smartkasir.owner.password' => null]);

        // Called directly: `db:seed` would stop to ask for confirmation in production.
        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->__invoke();

        $this->assertSame(['pemilik@kafe.test'], User::pluck('email')->all());
        $owner = User::firstOrFail();
        $this->assertTrue($owner->hasRole('owner'));
        $this->assertFalse(Hash::check('password', $owner->password));
        $this->assertSame(0, Product::count(), 'Produk contoh tidak boleh masuk ke toko sungguhan.');
    }

    public function test_preflight_fails_on_development_settings(): void
    {
        $this->seed();

        $this->artisan('app:preflight')
            ->expectsOutputToContain('APP_ENV=production')
            ->expectsOutputToContain('owner@smartkasir.com')
            ->assertFailed();
    }

    public function test_login_ignores_remembered_page_the_role_cannot_open(): void
    {
        $this->seed();
        $kitchen = \App\Models\User::factory()->create(['email' => 'dapur@example.com']);
        $kitchen->assignRole('kitchen');

        $this->get('/pos')->assertRedirect('/login');
        $this->post('/login', ['email' => 'dapur@example.com', 'password' => 'password'])
            ->assertRedirect(route('tickets.index', 'kitchen'));

        auth()->logout();
        $this->get('/tickets/kitchen')->assertRedirect('/login');
        $this->post('/login', ['email' => 'admin@smartkasir.com', 'password' => 'password'])
            ->assertRedirect('/tickets/kitchen');

        // The owner only monitors: the kitchen screen would be a 403, so go home instead.
        auth()->logout();
        $this->get('/tickets/kitchen')->assertRedirect('/login');
        $this->post('/login', ['email' => 'owner@smartkasir.com', 'password' => 'password'])
            ->assertRedirect(route('dashboard'));
    }
}
