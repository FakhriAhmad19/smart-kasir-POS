<?php

namespace Tests\Feature;

use App\Models\CafeTable;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReservationTest extends TestCase
{
    use RefreshDatabase;

    private User $kasir;
    private CafeTable $table;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Setting::set('tax_rate', '0');
        Setting::set('service_charge_rate', '0');
        $this->kasir = $this->demoUser('kasir@smartkasir.com');
        $this->table = CafeTable::firstOrFail();
    }

    private function book(array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->kasir)->post('/reservations', $overrides + [
            'customer_name' => 'Budi',
            'customer_phone' => '0812-3456-7890',
            'party_size' => 4,
            'reserved_at' => now()->addHours(3)->format('Y-m-d\TH:i'),
            'table_id' => $this->table->id,
            'deposit_amount' => 50000,
            'deposit_method' => 'cash',
        ]);
    }

    private function product(): Product
    {
        return Product::where('is_raw_material', false)->where('is_active', true)->where('stock', '>', 5)->firstOrFail();
    }

    public function test_reservation_requires_deposit_and_open_shift(): void
    {
        $this->book()->assertSessionHas('error');
        $this->assertSame(0, Reservation::count());

        $this->openShiftFor($this->kasir);
        $this->book(['deposit_amount' => null])->assertSessionHasErrors('deposit_amount');
        $this->book(['deposit_amount' => 0])->assertSessionHasErrors('deposit_amount');
        $this->assertSame(0, Reservation::count());

        $this->book()->assertRedirect()->assertSessionHas('success');
        $r = Reservation::firstOrFail();
        $this->assertSame('booked', $r->status);
        $this->assertSame('held', $r->deposit_status);
        $this->assertSame($this->table->name, $r->table_name);
    }

    public function test_same_table_cannot_be_double_booked(): void
    {
        $this->openShiftFor($this->kasir);
        $this->book()->assertSessionHas('success');
        $this->book(['reserved_at' => now()->addHours(4)->format('Y-m-d\TH:i')])->assertSessionHas('error');
        $this->book(['reserved_at' => now()->addHours(6)->format('Y-m-d\TH:i')])->assertSessionHas('success');
        $this->assertSame(2, Reservation::count());
    }

    public function test_deposit_is_deducted_from_bill_and_counted_once_in_shift(): void
    {
        $shift = $this->openShiftFor($this->kasir);
        $this->book();
        $r = Reservation::firstOrFail();
        $this->actingAs($this->kasir)->post("/reservations/{$r->id}/seat")->assertSessionHas('success');

        $product = $this->product();
        $qty = (int) ceil(80000 / (float) $product->selling_price);
        $this->actingAs($this->kasir)->postJson('/pos/bills', [
            'order_type' => 'dine_in', 'table_id' => $this->table->id,
            'items' => [['id' => $product->id, 'quantity' => $qty]],
        ])->assertOk();
        $bill = Transaction::open()->firstOrFail();
        $total = (float) $bill->fresh()->final_amount;

        // Direct checkout on that table would skip the DP: refused.
        $this->actingAs($this->kasir)->postJson('/pos/checkout', [
            'order_type' => 'dine_in', 'table_id' => $this->table->id,
            'items' => [['id' => $product->id, 'quantity' => 1]],
            'payment_method' => 'qris', 'paid_amount' => 0,
        ])->assertStatus(422);

        $this->actingAs($this->kasir)->getJson("/pos/bills/{$bill->id}")->assertJsonPath('reservation.id', $r->id);
        // Paying without the DP is refused so the guest is never charged twice.
        $this->actingAs($this->kasir)->postJson("/pos/bills/{$bill->id}/pay", ['payment_method' => 'qris', 'paid_amount' => 0])
            ->assertStatus(422);

        $due = $total - 50000;
        $this->actingAs($this->kasir)->postJson("/pos/bills/{$bill->id}/pay", [
            'payment_method' => 'cash', 'paid_amount' => $due - 1, 'reservation_id' => $r->id,
        ])->assertStatus(422);
        $this->actingAs($this->kasir)->postJson("/pos/bills/{$bill->id}/pay", [
            'payment_method' => 'cash', 'paid_amount' => $due, 'reservation_id' => $r->id,
        ])->assertOk()->assertJsonPath('transaction.change_amount', '0.00');

        $paid = $bill->fresh();
        $this->assertSame('50000.00', $paid->deposit_amount);
        $this->assertSame($r->id, $paid->app_reservation_id);
        $this->assertSame('completed', $r->fresh()->status);
        $this->assertSame('applied', $r->fresh()->deposit_status);

        // Drawer: opening cash + DP (when booked) + what was paid at the till = full bill once.
        $money = $shift->fresh()->moneySummary();
        $this->assertEqualsWithDelta($due, $money['cash_sales'], 0.01);
        $this->assertEqualsWithDelta(50000, $money['deposit_cash'], 0.01);
        $this->assertEqualsWithDelta(100000 + $total, $money['expected_cash'], 0.01);
    }

    public function test_deposit_larger_than_bill_returns_the_rest_in_cash(): void
    {
        $shift = $this->openShiftFor($this->kasir);
        $this->book(['deposit_amount' => 500000]);
        $r = Reservation::firstOrFail();
        $this->actingAs($this->kasir)->post("/reservations/{$r->id}/seat");

        $product = $this->product();
        $this->actingAs($this->kasir)->postJson('/pos/bills', [
            'order_type' => 'dine_in', 'table_id' => $this->table->id,
            'items' => [['id' => $product->id, 'quantity' => 1]],
        ])->assertOk();
        $bill = Transaction::open()->firstOrFail();
        $total = (float) $bill->fresh()->final_amount;

        $this->actingAs($this->kasir)->postJson("/pos/bills/{$bill->id}/pay", [
            'payment_method' => 'qris', 'paid_amount' => 0, 'reservation_id' => $r->id,
        ])->assertOk();

        $paid = $bill->fresh();
        $this->assertSame('cash', $paid->payment_method);
        $this->assertEqualsWithDelta(500000 - $total, (float) $paid->change_amount, 0.01);
        $this->assertEqualsWithDelta(100000 + $total, $shift->fresh()->moneySummary()['expected_cash'], 0.01);
    }

    public function test_refund_needs_pin_and_leaves_drawer_unchanged(): void
    {
        Setting::set('supervisor_pin_hash', Hash::make('2468'));
        $shift = $this->openShiftFor($this->kasir);
        $this->book();
        $r = Reservation::firstOrFail();

        $this->actingAs($this->kasir)->post("/reservations/{$r->id}/cancel", ['reason' => 'Tamu batal', 'deposit_action' => 'refund'])
            ->assertSessionHasErrors('supervisor_pin');
        $this->actingAs($this->kasir)->post("/reservations/{$r->id}/cancel", ['reason' => 'Tamu batal', 'deposit_action' => 'refund', 'supervisor_pin' => '1111'])
            ->assertSessionHas('error');
        $this->assertSame('booked', $r->fresh()->status);

        $this->actingAs($this->kasir)->post("/reservations/{$r->id}/cancel", ['reason' => 'Tamu batal', 'deposit_action' => 'refund', 'supervisor_pin' => '2468'])
            ->assertSessionHas('success');
        $this->assertSame('refunded', $r->fresh()->deposit_status);
        $this->assertEqualsWithDelta(100000, $shift->fresh()->moneySummary()['expected_cash'], 0.01);
    }

    public function test_no_show_forfeits_deposit_into_net_profit(): void
    {
        $this->openShiftFor($this->kasir);
        $this->book(['reserved_at' => now()->addMinutes(30)->format('Y-m-d\TH:i')]);
        $r = Reservation::firstOrFail();

        // Too early to call it a no-show.
        $this->actingAs($this->kasir)->post("/reservations/{$r->id}/no-show")->assertSessionHas('error');

        $this->travel(2)->hours();
        $this->actingAs($this->kasir)->post("/reservations/{$r->id}/no-show")->assertSessionHas('success');
        $this->assertSame('forfeited', $r->fresh()->deposit_status);

        $summary = app(\App\Services\SalesReportService::class)->summary(now()->toDateString(), now()->toDateString());
        $this->assertEqualsWithDelta(50000, $summary['forfeitedDeposits'], 0.01);
        $this->assertEqualsWithDelta(50000, (float) $summary['netProfit'], 0.01);
    }

    public function test_access_by_role(): void
    {
        $this->actingAs($this->demoUser('admin@smartkasir.com'))->get('/reservations')->assertOk()->assertSee('id="modalReservation"', false);
        $this->actingAs($this->demoUser('owner@smartkasir.com'))->get('/reservations')->assertOk()->assertDontSee('id="modalReservation"', false);
        $this->actingAs($this->demoUser('owner@smartkasir.com'))->post('/reservations', [])->assertForbidden();
        $this->actingAs($this->demoUser('waiter@smartkasir.com'))->get('/reservations')->assertForbidden();
        $this->actingAs($this->kasir)->get('/reservations')->assertOk();
    }

    public function test_booked_table_is_flagged_for_waiter_and_cashier(): void
    {
        $this->openShiftFor($this->kasir);
        $this->book(['reserved_at' => now()->addHour()->format('Y-m-d\TH:i')]);

        $row = collect($this->actingAs($this->demoUser('waiter@smartkasir.com'))->getJson('/waiter/tables')->json('tables'))
            ->firstWhere('id', $this->table->id);
        $this->assertSame('Budi', $row['reservation']['name']);

        $this->actingAs($this->kasir)->get('/pos')->assertOk()->assertSee('Reservasi ' . now()->addHour()->format('H:i') . ' (Budi)', false);
    }

    public function test_seated_guest_keeps_the_table_taken_before_ordering(): void
    {
        $this->openShiftFor($this->kasir);
        $this->book(['reserved_at' => now()->addHour()->format('Y-m-d\TH:i')]);
        $r = Reservation::latest('id')->firstOrFail();
        $this->actingAs($this->kasir)->post("/reservations/{$r->id}/seat")->assertSessionHas('success');

        // No bill yet, but the waiter must not see the table as free.
        $row = collect($this->actingAs($this->demoUser('waiter@smartkasir.com'))->getJson('/waiter/tables')->json('tables'))
            ->firstWhere('id', $this->table->id);
        $this->assertNull($row['bill']);
        $this->assertTrue($row['reservation']['seated']);
        $this->assertSame('Budi', $row['reservation']['name']);

        $this->actingAs($this->kasir)->get('/pos')->assertOk()->assertSee('Tamu reservasi datang (Budi)', false);

        // The waiter leaves the name empty: the bill still carries the guest's name.
        $this->actingAs($this->demoUser('waiter@smartkasir.com'))->postJson('/waiter/orders', [
            'table_id' => $this->table->id,
            'items' => [['id' => $this->product()->id, 'quantity' => 1]],
        ])->assertOk();
        $this->assertSame('Budi', Transaction::open()->where('app_table_id', $this->table->id)->value('customer_name'));
    }
}
