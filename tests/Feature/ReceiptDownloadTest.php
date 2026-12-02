<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceiptDownloadTest extends TestCase
{
    use RefreshDatabase;

    private function paidSale(User $kasir): Transaction
    {
        $this->openShiftFor($kasir);
        $product = Product::where('sku', 'MNM-003')->firstOrFail();
        $this->actingAs($kasir)->postJson('/pos/checkout', [
            'items' => [['id' => $product->id, 'quantity' => 1]],
            'payment_method' => 'cash',
            'paid_amount' => 10000,
        ])->assertOk();

        return Transaction::latest('id')->firstOrFail();
    }

    public function test_cashier_downloads_receipt_as_thermal_sized_pdf(): void
    {
        $this->seed();
        $kasir = $this->demoUser('kasir@smartkasir.com');
        $trx = $this->paidSale($kasir);

        $res = $this->actingAs($kasir)->get("/pos/receipt/{$trx->id}/download");
        $res->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('attachment; filename=Struk-', $res->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $res->getContent());
        // 58mm wide by default, 80mm on request.
        $this->assertMatchesRegularExpression('#/MediaBox \[0\.000 0\.000 164\.4#', $res->getContent());
        $this->assertMatchesRegularExpression(
            '#/MediaBox \[0\.000 0\.000 226\.7#',
            $this->actingAs($kasir)->get("/pos/receipt/{$trx->id}/download?paper=80")->getContent()
        );
    }

    public function test_other_cashier_cannot_download_someone_elses_receipt(): void
    {
        $this->seed();
        $trx = $this->paidSale($this->demoUser('kasir@smartkasir.com'));
        $other = User::factory()->create();
        $other->assignRole('kasir');

        $this->actingAs($other)->get("/pos/receipt/{$trx->id}/download")->assertForbidden();
        $this->actingAs($this->demoUser('owner@smartkasir.com'))->get("/pos/receipt/{$trx->id}/download")->assertOk();
        $this->actingAs($this->demoUser('owner@smartkasir.com'))->get("/pos/receipt/{$trx->id}")->assertOk();
    }

    public function test_staff_without_cashier_or_report_access_cannot_open_receipts(): void
    {
        $this->seed();
        $trx = $this->paidSale($this->demoUser('kasir@smartkasir.com'));
        $barista = $this->demoUser('barista@smartkasir.com');

        $this->actingAs($barista)->get("/pos/receipt/{$trx->id}")->assertForbidden();

        // Open bills are shared between cashiers, but still not with other roles.
        $trx->forceFill(['status' => \App\Models\Transaction::STATUS_OPEN])->save();
        $this->actingAs($barista)->get("/pos/receipt/{$trx->id}")->assertForbidden();
        $this->actingAs($barista)->get("/pos/receipt/{$trx->id}/download")->assertForbidden();
    }

    public function test_demo_seed_has_cafe_menu_stations_and_all_staff_roles(): void
    {
        $this->seed();

        $this->assertSame(0, Product::whereHas('category', fn ($q) => $q->where('slug', 'minuman'))->where('station', '!=', 'barista')->count());
        $this->assertSame(0, Product::whereHas('category', fn ($q) => $q->where('slug', 'makanan-snack'))->where('station', '!=', 'kitchen')->count());
        $this->assertFalse(Product::where('sku', 'like', 'SBK-%')->exists(), 'Produk sembako bukan menu kafe.');
        $this->assertTrue(Product::where('sku', 'MKN-004')->firstOrFail()->modifierGroups()->where('name', 'Level Pedas')->exists());

        foreach (['owner', 'admin', 'kasir', 'waiter', 'barista', 'kitchen'] as $role) {
            $this->assertTrue(User::role($role)->exists(), "Akun {$role} belum ada.");
        }
        $this->assertSame('Restoku', \App\Models\Setting::get('store_name'));
    }

    public function test_ticket_board_exposes_live_fingerprints(): void
    {
        $this->seed();
        $admin = $this->demoUser('admin@smartkasir.com');
        $this->actingAs($this->demoUser('waiter@smartkasir.com'))->postJson('/waiter/orders', [
            'table_id' => \App\Models\CafeTable::firstOrFail()->id,
            'items' => [['id' => Product::where('sku', 'MKN-002')->firstOrFail()->id, 'quantity' => 1]],
        ])->assertOk();
        $detailId = \App\Models\TransactionDetail::latest('id')->value('id');

        $this->actingAs($admin)->get('/tickets/kitchen')->assertOk()
            ->assertSee('id="ticketBoard"', false)
            ->assertSee("data-active='[{$detailId}]'", false)
            ->assertSee('soundToggle', false);
    }
}
