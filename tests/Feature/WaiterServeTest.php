<?php

namespace Tests\Feature;

use App\Models\CafeTable;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WaiterServeTest extends TestCase
{
    use RefreshDatabase;

    private function orderAtTable(): TransactionDetail
    {
        $product = Product::whereHas('category', fn ($q) => $q->where('slug', 'makanan-snack'))->firstOrFail();
        $this->actingAs($this->demoUser('waiter@smartkasir.com'))->postJson('/waiter/orders', [
            'table_id' => CafeTable::firstOrFail()->id,
            'customer_name' => 'Andi',
            'items' => [['id' => $product->id, 'quantity' => 1]],
        ])->assertOk();

        return TransactionDetail::latest('id')->firstOrFail();
    }

    public function test_ready_item_appears_for_waiter_and_can_be_marked_served(): void
    {
        $this->seed();
        $detail = $this->orderAtTable();
        $waiter = $this->demoUser('waiter@smartkasir.com');

        // Not ready yet: nothing to deliver, and it cannot be marked served.
        $this->actingAs($waiter)->getJson('/waiter/tables')->assertJsonPath('deliveries', []);
        $this->actingAs($waiter)->postJson('/waiter/served', ['detail_ids' => [$detail->id]])->assertOk();
        $this->assertSame('pending', $detail->fresh()->ticket_status);

        $this->actingAs($this->demoUser('kitchen@smartkasir.com'))
            ->patch("/tickets/kitchen/{$detail->id}/status", ['ticket_status' => 'ready']);

        $this->actingAs($waiter)->getJson('/waiter/tables')
            ->assertJsonPath('deliveries.0.table_name', CafeTable::firstOrFail()->name)
            ->assertJsonPath('deliveries.0.items.0.id', $detail->id);

        $this->actingAs($waiter)->postJson('/waiter/served', ['detail_ids' => [$detail->id]])
            ->assertOk()->assertJsonPath('deliveries', []);
        $this->assertSame('served', $detail->fresh()->ticket_status);

        // The kitchen board shows it done and cannot pull it back.
        $kitchen = $this->demoUser('kitchen@smartkasir.com');
        $this->actingAs($kitchen)->get('/tickets/kitchen')->assertOk()->assertSee('Sudah diantar ke meja');
        $this->actingAs($kitchen)->patch("/tickets/kitchen/{$detail->id}/status", ['ticket_status' => 'pending'])->assertNotFound();
    }

    public function test_station_cannot_set_served_and_cashier_cannot_mark_delivery(): void
    {
        $this->seed();
        $detail = $this->orderAtTable();

        $this->actingAs($this->demoUser('kitchen@smartkasir.com'))
            ->patch("/tickets/kitchen/{$detail->id}/status", ['ticket_status' => 'served'])
            ->assertSessionHasErrors('ticket_status');
        $this->actingAs($this->demoUser('kasir@smartkasir.com'))
            ->postJson('/waiter/served', ['detail_ids' => [$detail->id]])->assertForbidden();
    }

    public function test_guest_sees_served_status(): void
    {
        $this->seed();
        $detail = $this->orderAtTable();
        $detail->update(['ticket_status' => 'served']);
        auth()->logout();

        $this->getJson('/order/' . CafeTable::firstOrFail()->qr_token . '/status')
            ->assertJsonPath('order.items.0.status', 'served');
        $this->assertSame(Transaction::STATUS_OPEN, $detail->transaction->status);
    }

    public function test_signed_in_staff_opening_login_go_to_their_own_screen(): void
    {
        $this->seed();

        $this->actingAs($this->demoUser('waiter@smartkasir.com'))->get('/login')->assertRedirect(route('waiter.index'));
        $this->actingAs($this->demoUser('barista@smartkasir.com'))->get('/login')->assertRedirect(route('tickets.index', 'barista'));
        $this->actingAs($this->demoUser('kitchen@smartkasir.com'))->get('/login')->assertRedirect(route('tickets.index', 'kitchen'));
    }
}
