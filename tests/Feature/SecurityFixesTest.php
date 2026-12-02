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
        $this->actingAs($this->demoUser('admin@smartkasir.com'))->get('/tickets/kitchen')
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

        $this->actingAs($this->demoUser('admin@smartkasir.com'))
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

    // ---- Round 2 findings -------------------------------------------------

    private function waiterBill(?string $notes = null): Transaction
    {
        $this->actingAs($this->demoUser('waiter@smartkasir.com'))->postJson('/waiter/orders', [
            'table_id' => CafeTable::firstOrFail()->id,
            'notes' => $notes,
            'items' => [
                ['id' => $this->product('MKN-002')->id, 'quantity' => 2],
                ['id' => $this->product('MNM-003')->id, 'quantity' => 1],
            ],
        ])->assertOk();

        return Transaction::open()->latest('id')->firstOrFail();
    }

    public function test_cost_price_never_reaches_the_cashier(): void
    {
        $bill = $this->waiterBill();
        $kasir = $this->demoUser('kasir@smartkasir.com');
        $this->openShiftFor($kasir);

        $show = $this->actingAs($kasir)->getJson("/pos/bills/{$bill->id}")->assertOk();
        $this->assertStringNotContainsString('purchase_price', $show->getContent());

        $paid = $this->actingAs($kasir)->postJson("/pos/bills/{$bill->id}/pay", ['payment_method' => 'qris', 'paid_amount' => 0])->assertOk();
        $this->assertStringNotContainsString('purchase_price', $paid->getContent());
    }

    public function test_messages_are_indonesian(): void
    {
        $kasir = $this->demoUser('kasir@smartkasir.com');
        $this->openShiftFor($kasir);
        $bill = $this->waiterBill();

        $this->actingAs($kasir)->postJson("/pos/bills/{$bill->id}/pay", ['payment_method' => 'cash', 'paid_amount' => 100000, 'discount_amount' => -5000])
            ->assertUnprocessable()->assertJsonPath('errors.discount_amount.0', 'diskon minimal 0.');

        $this->postJson('/order/token-salah', ['customer_name' => 'A', 'items' => []])
            ->assertNotFound()->assertJsonPath('message', 'QR meja tidak dikenali atau meja sedang tidak dipakai. Scan ulang QR di meja Anda atau panggil waiter.');
        $this->actingAs($kasir)->getJson('/pos/bills/999999')->assertNotFound()->assertJsonPath('message', 'Data tidak ditemukan.');
        $this->get('/order/token-salah')->assertNotFound()->assertSee('Halaman tidak ditemukan');
    }

    public function test_split_part_keeps_order_note_on_its_ticket(): void
    {
        $bill = $this->waiterBill('Alergi kacang')->load('details');
        $kasir = $this->demoUser('kasir@smartkasir.com');
        $this->openShiftFor($kasir);
        $line = $bill->details->first();

        $this->actingAs($kasir)->postJson("/pos/bills/{$bill->id}/pay", [
            'payment_method' => 'qris', 'paid_amount' => 0,
            'lines' => [['detail_id' => $line->id, 'quantity' => 1]],
        ])->assertOk();

        $part = Transaction::where('split_from_id', $bill->id)->firstOrFail();
        $this->assertSame('Alergi kacang', $part->notes);
    }

    public function test_open_bill_includes_tax_and_service_from_the_first_order(): void
    {
        Setting::set('tax_rate', '10');
        Setting::set('service_charge_rate', '5');
        $bill = $this->waiterBill();

        $this->assertGreaterThan(0, (float) $bill->tax_amount);
        $this->assertGreaterThan(0, (float) $bill->service_charge_amount);
        $this->assertEqualsWithDelta(
            (float) $bill->total_amount + (float) $bill->tax_amount + (float) $bill->service_charge_amount,
            (float) $bill->final_amount,
            0.01
        );
    }

    // ---- Round 2 security findings ---------------------------------------

    public function test_qr_token_variants_are_rejected(): void
    {
        $table = CafeTable::firstOrFail();
        $item = [['id' => $this->product('MKN-002')->id, 'quantity' => 1]];

        $this->get('/order/' . strtoupper($table->qr_token))->assertNotFound();
        $this->get('/order/' . strtolower($table->qr_token))->assertNotFound();
        $this->getJson('/order/' . $table->qr_token . '%20/status')->assertNotFound();
        $this->postJson('/order/' . strtoupper($table->qr_token), ['customer_name' => 'X', 'items' => $item])->assertNotFound();
        $this->get('/order/' . $table->qr_token)->assertOk();
        $this->assertSame(0, Transaction::count());
    }

    public function test_failed_logins_are_limited_per_account_and_accents_do_not_match(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->post('/login', ['email' => 'kasir@smartkasir.com', 'password' => 'salah'])
                ->assertSessionHasErrors('email');
        }

        // Correct password from yet another IP is still refused while the account is locked.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post('/login', ['email' => 'kasir@smartkasir.com', 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertStringStartsWith('Terlalu banyak percobaan masuk yang gagal untuk akun ini.', session('errors')->first('email'));
        $this->assertGuest();

        // An accented variant is a different (unknown) account, not a way around the lock.
        $this->post('/login', ['email' => 'ówner@smartkasir.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_successful_logins_do_not_use_up_the_failed_attempt_quota(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.1.0.{$i}"])
                ->post('/login', ['email' => 'owner@smartkasir.com', 'password' => 'password'])
                ->assertRedirect();
            auth()->logout();
        }
    }

    public function test_owner_resetting_a_staff_password_revokes_their_sessions(): void
    {
        $kasir = $this->demoUser('kasir@smartkasir.com');
        $oldToken = $kasir->remember_token;
        \Illuminate\Support\Facades\DB::table('app_sessions')->insert([
            'id' => 'sesi-lama-kasir', 'user_id' => $kasir->id, 'ip_address' => '10.9.9.9',
            'user_agent' => 'test', 'payload' => '', 'last_activity' => now()->timestamp,
        ]);

        $this->actingAs($this->demoUser('owner@smartkasir.com'))->put("/users/{$kasir->id}", [
            'name' => $kasir->name, 'email' => $kasir->email, 'role' => 'kasir', 'is_active' => 1,
            'password' => 'katasandibaru1', 'password_confirmation' => 'katasandibaru1',
        ])->assertRedirect('/users');

        $this->assertDatabaseMissing('app_sessions', ['id' => 'sesi-lama-kasir']);
        $this->assertNotSame($oldToken, $kasir->fresh()->remember_token);
    }

    public function test_guest_stock_message_hides_exact_count(): void
    {
        $table = CafeTable::firstOrFail();
        $product = $this->product('MKN-002');
        $product->update(['stock' => 3]);

        $res = $this->postJson("/order/{$table->qr_token}", ['customer_name' => 'A', 'items' => [['id' => $product->id, 'quantity' => 5]]])
            ->assertUnprocessable();
        $this->assertStringNotContainsString('3', $res->json('message'));
    }

    public function test_unknown_urls_also_get_security_headers(): void
    {
        $this->get('/halaman-tidak-ada')->assertNotFound()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeaderMissing('X-Powered-By');
    }

    public function test_paid_bill_status_hides_previous_guest_details(): void
    {
        $table = CafeTable::firstOrFail();
        $this->postJson("/order/{$table->qr_token}", ['customer_name' => 'Tamu Lama', 'notes' => 'rahasia',
            'items' => [['id' => $this->product('MKN-002')->id, 'quantity' => 1]]])->assertOk();
        $kasir = $this->demoUser('kasir@smartkasir.com');
        $this->openShiftFor($kasir);
        $bill = Transaction::open()->firstOrFail();
        $this->actingAs($kasir)->postJson("/pos/bills/{$bill->id}/pay", ['payment_method' => 'qris', 'paid_amount' => 0])->assertOk();
        auth()->logout();

        $res = $this->getJson("/order/{$table->qr_token}/status")->assertOk()->assertJsonPath('order.paid', true);
        $this->assertStringNotContainsString('Tamu Lama', $res->getContent());
        $this->assertStringNotContainsString('rahasia', $res->getContent());
    }

    public function test_old_tickets_can_no_longer_change_status(): void
    {
        $bill = $this->waiterBill();
        $detail = $bill->details()->where('station', 'kitchen')->firstOrFail();
        Transaction::whereKey($bill->id)->update(['created_at' => now()->subDays(2)]);

        $this->actingAs($this->demoUser('admin@smartkasir.com'))
            ->patch("/tickets/kitchen/{$detail->id}/status", ['ticket_status' => 'ready'])->assertNotFound();
    }

    public function test_login_on_a_shared_device_skips_a_page_the_new_role_cannot_open(): void
    {
        // Kitchen session expired on /tickets/kitchen; the barista logs in on the same tablet.
        $this->get('/tickets/kitchen')->assertRedirect('/login');
        $this->post('/login', ['email' => 'barista@smartkasir.com', 'password' => 'password'])
            ->assertRedirect(route('tickets.index', 'barista'));
        auth()->logout();

        $this->get('/reservations')->assertRedirect('/login');
        $this->post('/login', ['email' => 'waiter@smartkasir.com', 'password' => 'password'])
            ->assertRedirect(route('waiter.index'));
        auth()->logout();

        // A page the role may open is still honoured.
        $this->get('/tickets/kitchen')->assertRedirect('/login');
        $this->post('/login', ['email' => 'kitchen@smartkasir.com', 'password' => 'password'])
            ->assertRedirect(route('tickets.index', 'kitchen'));
    }
}
