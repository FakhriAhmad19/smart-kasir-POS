<?php

namespace Tests\Feature;

use App\Models\CafeTable;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Regression tests for the findings in docs/LAPORAN_TES_2026-12-01.md. */
class SecurityFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Setting::set('supervisor_pin_hash', Hash::make('2468'));
    }

    private function product(string $sku): Product
    {
        return Product::where('sku', $sku)->firstOrFail();
    }

    public function test_qr_status_polling_does_not_block_ordering(): void
    {
        $table = CafeTable::firstOrFail();
        for ($i = 0; $i < 15; $i++) {
            $this->getJson("/order/{$table->qr_token}/status")->assertOk();
        }

        $this->postJson("/order/{$table->qr_token}", [
            'customer_name' => 'Andi',
            'items' => [['id' => $this->product('MKN-002')->id, 'quantity' => 1]],
        ])->assertOk()->assertJsonPath('order.invoice_number', null);
    }

    public function test_qr_order_limit_is_per_table_and_answers_in_indonesian(): void
    {
        [$a, $b] = CafeTable::orderBy('id')->take(2)->get();
        $item = [['id' => $this->product('MKN-002')->id, 'quantity' => 1]];

        for ($i = 0; $i < 6; $i++) {
            $this->postJson("/order/{$a->qr_token}", ['customer_name' => 'A', 'items' => $item])->assertOk();
        }
        $this->postJson("/order/{$a->qr_token}", ['customer_name' => 'A', 'items' => $item])
            ->assertStatus(429)->assertJsonPath('message', 'Terlalu banyak pesanan dalam waktu singkat. Tunggu sebentar lalu coba lagi.');

        // Another table on the same café Wi-Fi is not affected.
        $this->postJson("/order/{$b->qr_token}", ['customer_name' => 'B', 'items' => $item])->assertOk();
    }

    public function test_guest_validation_messages_are_indonesian(): void
    {
        $table = CafeTable::firstOrFail();
        $this->postJson("/order/{$table->qr_token}", [
            'customer_name' => 'Andi',
            'items' => [['id' => $this->product('MKN-002')->id, 'quantity' => 0]],
        ])->assertUnprocessable()->assertJsonPath('errors', fn ($e) => collect($e)->flatten()->contains('Jumlah menu minimal 1.'));
    }

    public function test_order_notes_reach_tickets_and_follow_up_notes_are_kept(): void
    {
        $waiter = $this->demoUser('waiter@smartkasir.com');
        $table = CafeTable::firstOrFail();
        $item = [['id' => $this->product('MKN-002')->id, 'quantity' => 1]];

        $this->actingAs($waiter)->postJson('/waiter/orders', ['table_id' => $table->id, 'items' => $item, 'notes' => 'Datang 4 orang'])->assertOk();
        $this->actingAs($waiter)->postJson('/waiter/orders', ['table_id' => $table->id, 'items' => $item, 'notes' => 'Alergi kacang'])->assertOk();

        $bill = Transaction::open()->firstOrFail();
        $this->assertSame("Datang 4 orang\nAlergi kacang", $bill->notes);
        $this->actingAs($this->demoUser('owner@smartkasir.com'))->get('/tickets/kitchen')
            ->assertSee('Catatan pesanan')->assertSee('Alergi kacang');
    }

    public function test_large_discount_needs_supervisor_pin_and_cannot_exceed_total(): void
    {
        $kasir = $this->demoUser('kasir@smartkasir.com');
        $this->openShiftFor($kasir);
        $product = $this->product('MKN-002'); // Rp12.500
        $sale = fn (array $extra) => $this->actingAs($kasir)->postJson('/pos/checkout', [
            'items' => [['id' => $product->id, 'quantity' => 1]],
            'payment_method' => 'qris',
            'paid_amount' => 0,
        ] + $extra);

        $sale(['discount_amount' => 1000])->assertOk(); // 8% is fine
        $sale(['discount_amount' => 5000])->assertStatus(422)->assertJsonPath('needs_supervisor_pin', true);
        $sale(['discount_amount' => 5000, 'supervisor_pin' => '1111'])->assertForbidden();
        $sale(['discount_amount' => 5000, 'supervisor_pin' => '2468'])->assertOk();
        $sale(['discount_amount' => 99999, 'supervisor_pin' => '2468'])->assertStatus(422)->assertJsonPath('needs_supervisor_pin', false);

        $this->assertSame(2, Transaction::paid()->count());
    }

    public function test_deactivated_user_is_signed_out_on_next_request(): void
    {
        $kasir = $this->demoUser('kasir@smartkasir.com');
        $this->actingAs($kasir)->get('/dashboard')->assertOk();

        $kasir->update(['is_active' => false]);
        $this->actingAs($kasir->fresh())->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_removed_line_status_cannot_be_changed(): void
    {
        $waiter = $this->demoUser('waiter@smartkasir.com');
        $this->actingAs($waiter)->postJson('/waiter/orders', [
            'table_id' => CafeTable::firstOrFail()->id,
            'items' => [['id' => $this->product('MKN-002')->id, 'quantity' => 1]],
        ])->assertOk();
        $detail = TransactionDetail::latest('id')->firstOrFail();
        $detail->update(['quantity' => 0, 'voided_quantity' => 1]);

        $this->actingAs($this->demoUser('owner@smartkasir.com'))
            ->patch("/tickets/kitchen/{$detail->id}/status", ['ticket_status' => 'ready'])->assertNotFound();
        $this->assertSame('pending', $detail->fresh()->ticket_status);
    }

    public function test_array_inputs_and_password_reset_routes_are_rejected(): void
    {
        $this->get('/forgot-password')->assertNotFound();

        $kasir = $this->demoUser('kasir@smartkasir.com');
        $this->openShiftFor($kasir);
        $this->actingAs($kasir)->getJson('/pos/search?keyword[]=x')->assertUnprocessable();
        $this->actingAs($kasir)->getJson('/pos/search?keyword=kopi')->assertOk()
            ->assertJsonMissingPath('products.0.purchase_price');

        $this->actingAs($this->demoUser('waiter@smartkasir.com'))->postJson('/waiter/orders', [
            'table_id' => CafeTable::firstOrFail()->id,
            'items' => [['id' => [1, 2], 'quantity' => 1]],
        ])->assertUnprocessable();
    }

    public function test_security_headers_are_sent(): void
    {
        $this->get('/login')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('X-Powered-By')
            ->assertHeader('Content-Security-Policy');
    }
}
