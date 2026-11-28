<?php

namespace Tests\Feature;

use App\Models\CafeTable;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TableOrderTest extends TestCase
{
    use RefreshDatabase;

    private function minuman(): Product
    {
        return Product::whereHas('category', fn ($q) => $q->where('slug', 'minuman'))->firstOrFail();
    }

    private function makanan(): Product
    {
        return Product::whereHas('category', fn ($q) => $q->where('slug', 'makanan-snack'))->firstOrFail();
    }

    public function test_waiter_order_becomes_open_bill_and_reaches_tickets_before_payment(): void
    {
        $this->seed();
        $waiter = $this->demoUser('waiter@smartkasir.com');
        $owner = $this->demoUser('owner@smartkasir.com');
        $table = CafeTable::firstOrFail();
        $minuman = $this->minuman();
        $makanan = $this->makanan();

        $this->actingAs($waiter)->postJson('/waiter/orders', [
            'table_id' => $table->id,
            'customer_name' => 'Andi',
            'items' => [
                ['id' => $minuman->id, 'quantity' => 1],
                ['id' => $makanan->id, 'quantity' => 2],
            ],
        ])->assertOk()->assertJsonPath('success', true);

        $bill = Transaction::latest('id')->firstOrFail();
        $this->assertSame(Transaction::STATUS_OPEN, $bill->status);
        $this->assertSame('waiter', $bill->source);
        $this->assertSame($table->id, $bill->app_table_id);
        $this->assertSame('dine_in', $bill->order_type);
        $this->assertNull($bill->paid_at);

        $this->actingAs($owner)->get('/tickets/barista')
            ->assertOk()->assertSee($minuman->name)->assertDontSee($makanan->name)->assertSee('Belum bayar');
        $this->actingAs($owner)->get('/tickets/kitchen')
            ->assertOk()->assertSee($makanan->name)->assertDontSee($minuman->name);
    }

    public function test_second_order_on_same_table_is_added_to_its_open_bill(): void
    {
        $this->seed();
        $waiter = $this->demoUser('waiter@smartkasir.com');
        $table = CafeTable::firstOrFail();
        $product = $this->minuman();

        foreach ([1, 2] as $qty) {
            $this->actingAs($waiter)->postJson('/waiter/orders', [
                'table_id' => $table->id,
                'items' => [['id' => $product->id, 'quantity' => $qty]],
            ])->assertOk();
        }

        $this->assertSame(1, Transaction::open()->where('app_table_id', $table->id)->count());
        $bill = Transaction::open()->where('app_table_id', $table->id)->firstOrFail();
        $this->assertSame(3, (int) $bill->details()->sum('quantity'));
    }

    public function test_waiter_cannot_take_payment_and_lands_on_order_screen(): void
    {
        $this->seed();
        $waiter = $this->demoUser('waiter@smartkasir.com');

        $this->actingAs($waiter)->get('/waiter')->assertOk();
        $this->actingAs($waiter)->get('/pos')->assertForbidden();
        $this->actingAs($waiter)->get('/dashboard')->assertForbidden();
        $this->actingAs($waiter)->get('/')->assertRedirect(route('waiter.index'));

        auth()->logout();
        $this->post('/login', ['email' => 'waiter@smartkasir.com', 'password' => 'password'])
            ->assertRedirect(route('waiter.index'));
    }

    public function test_kasir_cannot_open_waiter_screen(): void
    {
        $this->seed();
        $this->actingAs($this->demoUser('kasir@smartkasir.com'))->get('/waiter')->assertForbidden();
    }

    public function test_guest_qr_order_opens_bill_without_login_and_cashier_collects_later(): void
    {
        $this->seed();
        $table = CafeTable::firstOrFail();
        $product = $this->makanan();

        $this->get("/order/{$table->qr_token}")->assertOk()->assertSee($table->name)->assertSee($product->name);

        $this->postJson("/order/{$table->qr_token}", [
            'customer_name' => 'Rina',
            'items' => [['id' => $product->id, 'quantity' => 1]],
        ])->assertOk()->assertJsonPath('order.table_name', $table->name);

        $bill = Transaction::latest('id')->firstOrFail();
        $this->assertSame('qr', $bill->source);
        $this->assertSame(Transaction::STATUS_OPEN, $bill->status);
        $this->assertNull($bill->app_user_id);
        $this->assertSame('Rina', $bill->customer_name);

        $kasir = $this->demoUser('kasir@smartkasir.com');
        $this->openShiftFor($kasir);
        $this->actingAs($kasir)->getJson('/pos/bills')->assertOk()->assertJsonPath('bills.0.source', 'qr');
        $this->actingAs($kasir)->postJson("/pos/bills/{$bill->id}/pay", [
            'payment_method' => 'cash',
            'paid_amount' => 1000000,
        ])->assertOk();

        $bill->refresh();
        $this->assertSame(Transaction::STATUS_PAID, $bill->status);
        $this->assertSame($kasir->id, $bill->app_user_id);
    }

    public function test_guest_must_give_name_and_cannot_use_unknown_or_inactive_table(): void
    {
        $this->seed();
        $table = CafeTable::firstOrFail();
        $item = [['id' => $this->minuman()->id, 'quantity' => 1]];

        $this->postJson("/order/{$table->qr_token}", ['items' => $item])
            ->assertUnprocessable()->assertJsonValidationErrors('customer_name');

        $this->get('/order/not-a-real-token')->assertNotFound();
        $this->postJson('/order/not-a-real-token', ['customer_name' => 'X', 'items' => $item])->assertNotFound();

        $table->update(['is_active' => false]);
        $this->get("/order/{$table->qr_token}")->assertNotFound();

        $this->assertSame(0, Transaction::count());
    }

    public function test_guest_cannot_order_raw_materials(): void
    {
        $this->seed();
        $table = CafeTable::firstOrFail();
        $raw = $this->makanan();
        $raw->update(['is_raw_material' => true, 'is_active' => true, 'stock' => 10]);

        $this->postJson("/order/{$table->qr_token}", [
            'customer_name' => 'Iseng',
            'items' => [['id' => $raw->id, 'quantity' => 1]],
        ])->assertUnprocessable();

        $this->assertSame(0, Transaction::count());
        $this->assertSame(10, $raw->fresh()->stock);
    }

    public function test_regenerating_table_qr_invalidates_old_link(): void
    {
        $this->seed();
        $owner = $this->demoUser('owner@smartkasir.com');
        $table = CafeTable::firstOrFail();
        $old = $table->qr_token;

        $this->actingAs($owner)->get('/tables/qr')->assertOk()->assertSee('<svg', false)->assertSee($table->name);
        $this->actingAs($owner)->post("/tables/{$table->id}/qr")->assertRedirect();

        $this->assertNotSame($old, $table->fresh()->qr_token);
        $this->get("/order/{$old}")->assertNotFound();
    }

    public function test_new_tables_get_a_qr_token(): void
    {
        $table = CafeTable::create(['name' => 'Meja Baru']);

        $this->assertSame(32, strlen($table->qr_token));
    }

    public function test_owner_can_create_waiter_account(): void
    {
        $this->seed();
        $this->actingAs($this->demoUser('owner@smartkasir.com'))->post('/users', [
            'name' => 'Waiter Baru',
            'email' => 'waiter.baru@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'waiter',
            'is_active' => 1,
        ])->assertRedirect('/users');

        $this->assertTrue(User::where('email', 'waiter.baru@example.com')->firstOrFail()->hasRole('waiter'));
    }
}
