<?php

namespace Tests\Feature;

use App\Models\CafeTable;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Removing items from / cancelling an open bill, guarded by the supervisor PIN. */
class BillCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private User $kasir;
    private Product $makanan;
    private Product $minuman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Setting::set('supervisor_pin_hash', Hash::make('2468'));
        $this->kasir = $this->demoUser('kasir@smartkasir.com');
        $this->openShiftFor($this->kasir);
        $this->makanan = Product::whereHas('category', fn ($q) => $q->where('slug', 'makanan-snack'))->firstOrFail();
        $this->minuman = Product::whereHas('category', fn ($q) => $q->where('slug', 'minuman'))->where('stock', '>', 5)->firstOrFail();
    }

    /** A waiter order on Meja 1: 3× makanan + 1× minuman. */
    private function waiterBill(): Transaction
    {
        $this->actingAs($this->demoUser('waiter@smartkasir.com'))->postJson('/waiter/orders', [
            'table_id' => CafeTable::firstOrFail()->id,
            'items' => [
                ['id' => $this->makanan->id, 'quantity' => 3],
                ['id' => $this->minuman->id, 'quantity' => 1],
            ],
        ])->assertOk();

        return Transaction::latest('id')->firstOrFail()->load('details');
    }

    private function remove(Transaction $bill, int $detailId, int $qty, string $pin = '2468')
    {
        return $this->actingAs($this->kasir)->postJson("/pos/bills/{$bill->id}/items/{$detailId}/remove", [
            'quantity' => $qty,
            'reason' => 'Salah input',
            'supervisor_pin' => $pin,
        ]);
    }

    public function test_partial_removal_returns_stock_updates_total_and_marks_ticket(): void
    {
        $stock = $this->makanan->stock;
        $bill = $this->waiterBill();
        $line = $bill->details->firstWhere('app_product_id', $this->makanan->id);

        $this->remove($bill, $line->id, 2)->assertOk()->assertJsonPath('transaction.status', 'open');

        $line->refresh();
        $this->assertSame(1, $line->quantity);
        $this->assertSame(2, $line->voided_quantity);
        $this->assertSame($this->kasir->id, $line->voided_by);
        $this->assertSame($stock - 1, $this->makanan->fresh()->stock);

        $expected = (float) $this->makanan->selling_price + (float) $this->minuman->selling_price;
        $this->assertEqualsWithDelta($expected, (float) $bill->fresh()->total_amount, 0.01);

        $this->actingAs($this->demoUser('owner@smartkasir.com'))->get('/tickets/kitchen')
            ->assertOk()->assertSee('−2 dibatalkan');
    }

    public function test_fully_removed_line_is_hidden_from_payment_and_shown_cancelled_on_ticket(): void
    {
        $bill = $this->waiterBill();
        $drink = $bill->details->firstWhere('app_product_id', $this->minuman->id);

        $this->remove($bill, $drink->id, 1)->assertOk();

        $this->actingAs($this->kasir)->getJson("/pos/bills/{$bill->id}")
            ->assertOk()->assertJsonCount(1, 'bill.details');

        $this->actingAs($this->demoUser('owner@smartkasir.com'))->get('/tickets/barista')
            ->assertOk()->assertSee($this->minuman->name)->assertSee('Dibatalkan');
    }

    public function test_removing_everything_cancels_the_bill(): void
    {
        $bill = $this->waiterBill();
        foreach ($bill->details as $detail) {
            $this->remove($bill, $detail->id, $detail->quantity)->assertOk();
        }

        $bill->refresh();
        $this->assertSame(Transaction::STATUS_CANCELLED, $bill->status);
        $this->assertSame(0, Transaction::open()->count());
    }

    public function test_wrong_or_missing_pin_changes_nothing(): void
    {
        $bill = $this->waiterBill();
        $line = $bill->details->first();

        $this->remove($bill, $line->id, 1, '0000')->assertForbidden()->assertJsonPath('message', 'PIN supervisor salah.');
        $this->actingAs($this->kasir)->postJson("/pos/bills/{$bill->id}/cancel", ['reason' => 'Batal', 'supervisor_pin' => '0000'])
            ->assertForbidden();

        $this->assertSame($line->quantity, $line->fresh()->quantity);
        $this->assertSame(Transaction::STATUS_OPEN, $bill->fresh()->status);
    }

    public function test_pin_is_locked_after_repeated_wrong_guesses(): void
    {
        $bill = $this->waiterBill();
        $line = $bill->details->first();

        for ($i = 0; $i < 5; $i++) {
            $this->remove($bill, $line->id, 1, '1111')->assertForbidden();
        }
        // Even the correct PIN is refused while locked.
        $this->remove($bill, $line->id, 1)->assertStatus(429);
        $this->assertSame($line->quantity, $line->fresh()->quantity);
    }

    public function test_pin_must_be_configured(): void
    {
        Setting::set('supervisor_pin_hash', null);
        $bill = $this->waiterBill();

        $this->remove($bill, $bill->details->first()->id, 1)->assertForbidden()
            ->assertJsonPath('message', 'PIN supervisor belum diatur. Owner dapat mengaturnya di menu Pengaturan.');
    }

    public function test_cannot_remove_item_of_another_bill_or_too_many(): void
    {
        $bill = $this->waiterBill();
        $line = $bill->details->firstWhere('app_product_id', $this->makanan->id);

        $this->remove($bill, $line->id, 4)->assertStatus(422);

        $this->actingAs($this->kasir)->postJson('/pos/bills', [
            'items' => [['id' => $this->minuman->id, 'quantity' => 1]],
            'order_type' => 'take_away',
            'customer_name' => 'Lain',
        ])->assertOk();
        $other = Transaction::latest('id')->firstOrFail();

        $this->remove($other, $line->id, 1)->assertStatus(422);
        $this->assertSame(3, $line->fresh()->quantity);
    }

    public function test_cancelled_bill_stays_on_ticket_marked_cancelled(): void
    {
        $bill = $this->waiterBill();
        $this->actingAs($this->kasir)->postJson("/pos/bills/{$bill->id}/cancel", ['reason' => 'Tamu pergi', 'supervisor_pin' => '2468'])
            ->assertOk();

        $this->actingAs($this->demoUser('owner@smartkasir.com'))->get('/tickets/kitchen')
            ->assertOk()->assertSee('DIBATALKAN')->assertSee('Tamu pergi');

        $detail = $bill->details->first();
        $this->actingAs($this->demoUser('owner@smartkasir.com'))
            ->patch("/tickets/kitchen/{$detail->id}/status", ['ticket_status' => 'preparing'])
            ->assertNotFound();
    }
}
