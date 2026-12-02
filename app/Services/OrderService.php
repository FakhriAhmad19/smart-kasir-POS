<?php

namespace App\Services;

use App\Exceptions\OrderException;
use App\Exceptions\SupervisorPinRequired;
use App\Models\CafeTable;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Shift;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\Setting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Creates, extends, pays, splits and cancels orders. Used both for
 * "pay now" checkout and for open bills (pay later), so pricing, stock and
 * numbering rules live in exactly one place.
 */
class OrderService
{
    /** Discounts above this share of the bill need the supervisor PIN. */
    public const DISCOUNT_WITHOUT_PIN = 0.10;

    private const MAX_INVOICE_ATTEMPTS = 5;

    /**
     * Create a new order. With $payment it is settled immediately; without,
     * it stays an open bill.
     *
     * @param  array  $items  validated cart lines
     * @param  array  $orderInfo  order_type, app_table_id, table_name, customer_name
     * @param  array|null  $payment  method, discount, paid_amount
     */
    public function create(array $items, array $orderInfo, ?array $payment, ?int $userId, ?string $notes = null, string $source = 'kasir'): Transaction
    {
        return $this->withInvoiceRetry(function () use ($items, $orderInfo, $payment, $userId, $notes, $source) {
            return DB::transaction(function () use ($items, $orderInfo, $payment, $userId, $notes, $source) {
                if ($payment === null && $orderInfo['app_table_id']) {
                    // Serialise on the table row so two cashiers cannot open
                    // two bills on the same table at the same moment.
                    CafeTable::whereKey($orderInfo['app_table_id'])->lockForUpdate()->first();
                    $existing = Transaction::open()->where('app_table_id', $orderInfo['app_table_id'])->first();
                    if ($existing) {
                        throw new OrderException("{$orderInfo['table_name']} sudah punya bill terbuka ({$existing->invoice_number}). Tambahkan pesanan ke bill tersebut.");
                    }
                }

                if ($payment !== null && ReservationService::heldForTable($orderInfo['app_table_id'] ?? null)) {
                    throw new OrderException("{$orderInfo['table_name']} punya DP reservasi. Simpan pesanan dengan Bayar Nanti, lalu bayar dari bill agar DP terpotong otomatis.");
                }

                // Reservation guest at this table: name the bill after them so the
                // cashier recognises the bill the DP will be deducted from.
                if (empty($orderInfo['customer_name'])) {
                    $orderInfo['customer_name'] = ReservationService::heldForTable($orderInfo['app_table_id'] ?? null)?->customer_name;
                }

                [$lines, $subtotal] = $this->buildLines($items);
                [$invoice, $queue] = $this->nextNumbers();

                $trx = Transaction::create([
                    'invoice_number' => $invoice,
                    'status' => Transaction::STATUS_OPEN,
                    'app_user_id' => $userId,
                    'opened_by' => $userId,
                    ...$orderInfo,
                    'source' => $source,
                    'queue_number' => $queue,
                    'total_amount' => $subtotal,
                    'discount_amount' => 0,
                    'tax_amount' => 0,
                    'service_charge_amount' => 0,
                    'final_amount' => $subtotal,
                    'paid_amount' => 0,
                    'change_amount' => 0,
                    'notes' => $notes,
                ]);
                $this->persistLines($trx, $lines);

                if ($payment !== null) {
                    $this->settle($trx, $payment, $userId);
                } else {
                    // An open bill shows tax/service right away, the same as after follow-up orders.
                    $this->recalculate($trx);
                }

                return $trx;
            });
        });
    }

    /**
     * An order placed at a dine-in table by a waiter or by the guest via
     * the table's QR code. It never takes payment: the items are added to
     * the table's open bill (opened if the table has none) so they reach
     * the kitchen/bar tickets right away, and the cashier collects later.
     */
    public function placeTableOrder(CafeTable $table, array $items, ?string $customerName, ?int $userId, string $source, ?string $notes = null): Transaction
    {
        return DB::transaction(function () use ($table, $items, $customerName, $userId, $source, $notes) {
            // Lock the table first so two first orders arriving together are
            // merged into one bill instead of the second being rejected.
            CafeTable::whereKey($table->id)->lockForUpdate()->first();
            $existing = Transaction::open()->where('app_table_id', $table->id)->first();

            if (! $existing) {
                return $this->create($items, [
                    'order_type' => 'dine_in',
                    'app_table_id' => $table->id,
                    'table_name' => $table->name,
                    'customer_name' => $customerName,
                ], null, $userId, $notes, $source);
            }

            $bill = $this->addItems($existing, $items);
            $changes = [];
            if ($customerName && ! $bill->customer_name) {
                $changes['customer_name'] = $customerName;
            }
            if ($notes) {
                // Follow-up orders keep their note (e.g. an allergy) instead of dropping it.
                $changes['notes'] = trim(($bill->notes ? $bill->notes . "\n" : '') . $notes);
            }
            if ($changes) {
                $bill->update($changes);
            }

            return $bill;
        });
    }

    /** Append more items to an open bill. */
    public function addItems(Transaction $bill, array $items): Transaction
    {
        return DB::transaction(function () use ($bill, $items) {
            $bill = $this->lockOpenBill($bill);
            [$lines] = $this->buildLines($items);
            $this->persistLines($bill, $lines);
            $this->recalculate($bill);

            return $bill;
        });
    }

    /**
     * Pay an open bill. When $splitLines is given and does not cover the
     * whole bill, only those quantities are moved to a new paid transaction
     * and the rest of the bill stays open.
     *
     * @param  array<int, array{detail_id: int, quantity: int}>|null  $splitLines
     * @return Transaction the paid transaction
     */
    public function pay(Transaction $bill, array $payment, int $userId, ?array $splitLines = null): Transaction
    {
        return $this->withInvoiceRetry(function () use ($bill, $payment, $userId, $splitLines) {
            return DB::transaction(function () use ($bill, $payment, $userId, $splitLines) {
                $bill = $this->lockOpenBill($bill);

                // A seated reservation's DP is used on the first payment from its table.
                $reservation = ReservationService::heldForTable($bill->app_table_id, lock: true);
                if ($reservation && (int) ($payment['reservation_id'] ?? 0) !== $reservation->id) {
                    throw new OrderException("Meja ini punya DP reservasi {$reservation->customer_name} (Rp" . number_format((float) $reservation->deposit_amount, 0, ',', '.') . '). Muat ulang bill agar DP ikut terpotong.');
                }

                $target = $splitLines !== null && ! $this->coversWholeBill($bill, $splitLines)
                    ? $this->splitOff($bill, $splitLines, $userId)
                    : $bill;

                $this->settle($target, $payment, $userId, $reservation);

                if ($reservation) {
                    $reservation->update([
                        'status' => Reservation::STATUS_COMPLETED,
                        'deposit_status' => Reservation::DEPOSIT_APPLIED,
                        'app_transaction_id' => $target->id,
                        'closed_at' => now(),
                        'closed_by' => $userId,
                    ]);
                }

                return $target;
            });
        });
    }

    /** Cancel an open bill and return its stock. */
    public function cancel(Transaction $bill, int $userId, string $reason): Transaction
    {
        return DB::transaction(function () use ($bill, $userId, $reason) {
            $bill = $this->lockOpenBill($bill);

            foreach ($bill->details as $detail) {
                Product::whereKey($detail->app_product_id)->increment('stock', $detail->quantity);
            }

            $bill->update([
                'status' => Transaction::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $userId,
                'cancel_reason' => $reason,
            ]);

            return $bill;
        });
    }

    /**
     * Remove some or all of one line from an open bill (wrong input, guest
     * changed their mind) and return its stock. The line is kept with the
     * removed quantity recorded, so the kitchen/bar ticket shows it as
     * cancelled and the audit trail stays. A bill left with nothing on it
     * is cancelled.
     */
    public function removeBillItem(Transaction $bill, TransactionDetail $detail, int $quantity, int $userId, string $reason): Transaction
    {
        return DB::transaction(function () use ($bill, $detail, $quantity, $userId, $reason) {
            $bill = $this->lockOpenBill($bill);
            $detail = $bill->details->firstWhere('id', $detail->id);
            if (! $detail) {
                throw new OrderException('Item tidak ada di bill ini. Muat ulang bill.');
            }
            if ($quantity < 1 || $quantity > $detail->quantity) {
                throw new OrderException('Jumlah item yang dihapus tidak valid.');
            }

            Product::whereKey($detail->app_product_id)->increment('stock', $quantity);
            $remaining = $detail->quantity - $quantity;
            $detail->update([
                'quantity' => $remaining,
                'voided_quantity' => (int) $detail->voided_quantity + $quantity,
                'voided_at' => now(),
                'voided_by' => $userId,
                'void_reason' => $reason,
                'subtotal' => (float) $detail->selling_price * $remaining,
            ]);

            if ((int) $bill->details()->sum('quantity') === 0) {
                $bill->update([
                    'status' => Transaction::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'cancelled_by' => $userId,
                    'cancel_reason' => $reason,
                ]);
            }
            $this->recalculate($bill);

            return $bill;
        });
    }

    /** Refund a fully paid transaction and return every sold item to stock. */
    public function refund(Transaction $transaction, int $userId, string $reason): Transaction
    {
        return DB::transaction(function () use ($transaction, $userId, $reason) {
            $transaction = Transaction::whereKey($transaction->id)->lockForUpdate()->first();
            if (! $transaction || $transaction->status !== Transaction::STATUS_PAID) {
                throw new OrderException('Hanya transaksi yang sudah dibayar yang dapat direfund.');
            }

            $details = $transaction->details()->lockForUpdate()->get();
            foreach ($details as $detail) {
                Product::whereKey($detail->app_product_id)->increment('stock', $detail->quantity);
                $detail->update([
                    'voided_quantity' => $detail->quantity,
                    'voided_at' => now(),
                    'voided_by' => $userId,
                    'void_reason' => $reason,
                    'quantity' => 0,
                    'subtotal' => 0,
                ]);
            }

            $transaction->update([
                'status' => Transaction::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $userId,
                'cancel_reason' => $reason,
                'refunded_amount' => $transaction->final_amount,
                'refunded_at' => now(),
                'refunded_by' => $userId,
            ]);

            return $transaction;
        });
    }

    /** Void part of one paid line and return its stock. */
    public function voidItem(TransactionDetail $detail, int $quantity, int $userId, string $reason): Transaction
    {
        return DB::transaction(function () use ($detail, $quantity, $userId, $reason) {
            $detail = TransactionDetail::whereKey($detail->id)->lockForUpdate()->first();
            $transaction = Transaction::whereKey($detail?->app_transaction_id)->lockForUpdate()->first();
            if (! $detail || ! $transaction || $transaction->status !== Transaction::STATUS_PAID) {
                throw new OrderException('Hanya item dari transaksi yang sudah dibayar yang dapat di-void.');
            }
            if ($quantity < 1 || $quantity > $detail->quantity) {
                throw new OrderException('Jumlah item void tidak valid.');
            }

            $lineAmount = (float) $detail->selling_price * $quantity;
            Product::whereKey($detail->app_product_id)->increment('stock', $quantity);
            $remaining = $detail->quantity - $quantity;
            $detail->update([
                'quantity' => $remaining,
                'voided_quantity' => (int) $detail->voided_quantity + $quantity,
                'voided_at' => now(),
                'voided_by' => $userId,
                'void_reason' => $reason,
                'subtotal' => (float) $detail->selling_price * $remaining,
            ]);

            $transaction->update(['refunded_amount' => (float) $transaction->refunded_amount + $lineAmount]);
            $this->recalculate($transaction->fresh());

            return $transaction;
        });
    }

    // ------------------------------------------------------------------

    /**
     * Lock products, validate stock and modifiers, deduct stock.
     * Must run inside a DB transaction.
     *
     * @return array{0: array<int, array>, 1: float}
     */
    private function buildLines(array $items): array
    {
        $lines = [];
        $subtotal = 0.0;

        foreach ($items as $item) {
            $product = Product::whereKey($item['id'])->lockForUpdate()->first();
            $qty = (int) $item['quantity'];

            if (! $product || ! $product->is_active || $product->is_raw_material) {
                $label = $product->name ?? ($item['name'] ?? 'yang dipilih');
                throw new OrderException("Menu '{$label}' sedang tidak tersedia. Hapus dari pesanan lalu coba lagi.");
            }
            if ($product->stock < $qty) {
                // No exact stock count: this message also reaches guests on the QR page.
                throw new OrderException("Stok '{$product->name}' tidak mencukupi untuk jumlah yang diminta. Kurangi jumlahnya atau pilih menu lain.");
            }

            // Price modifiers from master data, never from the client.
            [$snapshot, $modifierTotal] = $this->resolveModifiers($product, $item['modifier_option_ids'] ?? []);
            $unitPrice = (float) $product->selling_price + $modifierTotal;
            $lineSubtotal = $unitPrice * $qty;
            $subtotal += $lineSubtotal;

            $product->decrement('stock', $qty);

            $notes = isset($item['notes']) ? trim((string) $item['notes']) : '';
            $lines[] = [
                'app_product_id' => $product->id,
                'quantity' => $qty,
                'purchase_price' => $product->purchase_price,
                'selling_price' => $unitPrice,
                'modifiers' => $snapshot ?: null,
                'modifier_total' => $modifierTotal,
                'notes' => $notes !== '' ? $notes : null,
                'station' => $product->station ?: 'barista',
                'ticket_status' => TransactionDetail::TICKET_PENDING,
                'subtotal' => $lineSubtotal,
            ];
        }

        return [$lines, $subtotal];
    }

    private function persistLines(Transaction $trx, array $lines): void
    {
        foreach ($lines as $line) {
            $trx->details()->create($line);
        }
    }

    private function recalculate(Transaction $trx): void
    {
        $total = (float) $trx->details()->sum('subtotal');
        $discount = min((float) $trx->discount_amount, $total);
        $pricing = $this->calculateCharges($total, $discount);
        $trx->update([
            'total_amount' => $total,
            'discount_amount' => $discount,
            'tax_amount' => $pricing['tax'],
            'service_charge_amount' => $pricing['service'],
            'final_amount' => $pricing['final'],
        ]);
    }

    /** Apply discount + payment and mark the transaction as paid. */
    private function settle(Transaction $trx, array $payment, int $userId, ?Reservation $reservation = null): void
    {
        $this->recalculate($trx);
        $total = (float) $trx->total_amount;
        $discount = (float) ($payment['discount'] ?? 0);
        if ($discount > $total) {
            throw new OrderException('Diskon (Rp' . number_format($discount, 0, ',', '.') . ') melebihi total belanja (Rp' . number_format($total, 0, ',', '.') . ').');
        }
        if ($discount > $total * self::DISCOUNT_WITHOUT_PIN && empty($payment['supervisor_approved'])) {
            throw new SupervisorPinRequired('Diskon di atas ' . (self::DISCOUNT_WITHOUT_PIN * 100) . '% dari total memerlukan PIN supervisor.');
        }
        $pricing = $this->calculateCharges($total, $discount);
        $final = $pricing['final'];

        // The guest only pays what the reservation DP does not cover.
        $deposit = $reservation ? (float) $reservation->deposit_amount : 0.0;
        $due = $final - $deposit;
        $method = $payment['method'];

        if ($due <= 0 && $deposit > 0) {
            // DP covers the bill: nothing to collect, any excess DP is returned in cash.
            $method = 'cash';
            $paid = 0.0;
            $change = -$due;
        } elseif ($method === 'qris') {
            $paid = $due;
            $change = 0;
        } else {
            $paid = (float) $payment['paid_amount'];
            if ($paid < $due) {
                $label = $deposit > 0 ? 'sisa tagihan setelah DP' : 'total belanja';
                throw new OrderException('Nominal pembayaran Tunai (Rp' . number_format($paid, 0, ',', '.') . ") kurang dari {$label} (Rp" . number_format($due, 0, ',', '.') . ').');
            }
            $change = $paid - $due;
        }

        // Money goes into the drawer of the cashier who takes the payment.
        $shift = Shift::where('app_user_id', $userId)->where('status', 'open')->first();

        $trx->update([
            'status' => Transaction::STATUS_PAID,
            'paid_at' => now(),
            'app_user_id' => $userId,
            'app_shift_id' => $shift?->id,
            'discount_amount' => $discount,
            'tax_amount' => $pricing['tax'],
            'service_charge_amount' => $pricing['service'],
            'final_amount' => $final,
            'payment_method' => $method,
            'paid_amount' => $paid,
            'change_amount' => $change,
            'deposit_amount' => $deposit,
            'app_reservation_id' => $reservation?->id,
        ]);
    }

    private function lockOpenBill(Transaction $bill): Transaction
    {
        $locked = Transaction::whereKey($bill->id)->lockForUpdate()->first();
        if (! $locked || ! $locked->isOpen()) {
            throw new OrderException('Bill ini sudah ditutup (dibayar atau dibatalkan). Muat ulang daftar bill.');
        }

        return $locked->load('details');
    }

    private function coversWholeBill(Transaction $bill, array $splitLines): bool
    {
        $requested = collect($splitLines)->groupBy('detail_id')->map(fn ($g) => $g->sum('quantity'));

        return $bill->details->every(fn ($d) => (int) ($requested[$d->id] ?? 0) === $d->quantity);
    }

    /**
     * Move the requested quantities to a new transaction (split bill).
     */
    private function splitOff(Transaction $bill, array $splitLines, int $userId): Transaction
    {
        $details = $bill->details->keyBy('id');
        $requested = collect($splitLines)->groupBy('detail_id')->map(fn ($g) => (int) $g->sum('quantity'))->filter();

        if ($requested->isEmpty()) {
            throw new OrderException('Pilih minimal satu item untuk dibayar.');
        }
        foreach ($requested as $detailId => $qty) {
            $detail = $details->get($detailId);
            if (! $detail || $qty < 1 || $qty > $detail->quantity) {
                throw new OrderException('Jumlah item yang dibayar tidak valid. Muat ulang bill.');
            }
        }

        [$invoice] = $this->nextNumbers();
        $part = Transaction::create([
            'invoice_number' => $invoice,
            'status' => Transaction::STATUS_OPEN,
            'app_user_id' => $userId,
            'opened_by' => $bill->opened_by,
            'split_from_id' => $bill->id,
            'order_type' => $bill->order_type,
            'source' => $bill->source,
            'app_table_id' => $bill->app_table_id,
            'table_name' => $bill->table_name,
            'customer_name' => $bill->customer_name,
            'queue_number' => $bill->queue_number,
            'notes' => $bill->notes, // the kitchen/bar card of the paid part keeps the order note
            'total_amount' => 0,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'service_charge_amount' => 0,
            'final_amount' => 0,
            'paid_amount' => 0,
            'change_amount' => 0,
        ]);

        foreach ($requested as $detailId => $qty) {
            /** @var TransactionDetail $detail */
            $detail = $details->get($detailId);

            if ($qty === $detail->quantity) {
                $detail->update(['app_transaction_id' => $part->id]);
            } else {
                $detail->update([
                    'quantity' => $detail->quantity - $qty,
                    'subtotal' => (float) $detail->selling_price * ($detail->quantity - $qty),
                ]);
                $part->details()->create([
                    'app_product_id' => $detail->app_product_id,
                    'quantity' => $qty,
                    'purchase_price' => $detail->purchase_price,
                    'selling_price' => $detail->selling_price,
                    'modifiers' => $detail->modifiers,
                    'modifier_total' => $detail->modifier_total,
                    'notes' => $detail->notes,
                    'station' => $detail->station ?: 'barista',
                    'ticket_status' => $detail->ticket_status ?: TransactionDetail::TICKET_PENDING,
                    'subtotal' => (float) $detail->selling_price * $qty,
                ]);
            }
        }

        $this->recalculate($bill);

        return $part;
    }

    /**
     * Next invoice number and daily queue number. Locks today's rows so
     * concurrent orders serialise on the sequence. Must run in a transaction.
     *
     * @return array{0: string, 1: int}
     */
    private function nextNumbers(): array
    {
        $today = now()->today();
        $latest = Transaction::whereDate('created_at', $today)->lockForUpdate()->latest('id')->first();
        $seq = $latest ? ((int) substr($latest->invoice_number, -4)) + 1 : 1;
        $invoice = 'INV/' . now()->format('Ymd') . '/' . str_pad($seq, 4, '0', STR_PAD_LEFT);

        // MAX, not the latest row: split parts reuse their parent's queue number.
        $queue = ((int) Transaction::whereDate('created_at', $today)->max('queue_number')) + 1;

        return [$invoice, $queue];
    }

    /**
     * Retry when a concurrent order grabbed the same invoice number.
     */
    private function withInvoiceRetry(callable $fn): Transaction
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $fn();
            } catch (QueryException $e) {
                if (str_contains($e->getMessage(), 'invoice_number') && $attempt < self::MAX_INVOICE_ATTEMPTS) {
                    continue;
                }
                throw $e;
            }
        }
    }

    /**
     * Validate chosen modifier options against the product's groups and
     * return [snapshot, total price].
     *
     * @return array{0: array<int, array{group: string, option: string, price: float}>, 1: float}
     */
    private function resolveModifiers(Product $product, array $optionIds): array
    {
        $optionIds = array_values(array_unique(array_map('intval', $optionIds)));
        $groups = $product->modifierGroups()->with('activeOptions')->get();

        // Every requested id must be an active option of a group attached
        // to this product (rejects stale or crafted ids).
        $validIds = $groups->flatMap(fn ($g) => $g->activeOptions->pluck('id'))->all();
        if (array_diff($optionIds, $validIds)) {
            throw new OrderException("Pilihan varian untuk {$product->name} sudah tidak tersedia. Muat ulang halaman lalu pilih lagi.");
        }

        $snapshot = [];
        $total = 0.0;

        foreach ($groups as $group) {
            $chosen = $group->activeOptions->whereIn('id', $optionIds)->values();

            // Nothing picked for a required group: fall back to its default
            // option(s) — the same ones the POS modal pre-selects.
            if ($chosen->isEmpty() && $group->requiredMin() > 0) {
                $chosen = $group->activeOptions->where('is_default', true)->values();
            }

            $count = $chosen->count();
            if ($count < $group->requiredMin()) {
                throw new OrderException("Pilihan '{$group->name}' untuk {$product->name} wajib diisi.");
            }
            if ($group->max_select > 0 && $count > $group->max_select) {
                throw new OrderException("Pilihan '{$group->name}' untuk {$product->name} maksimal {$group->max_select}.");
            }

            foreach ($chosen as $option) {
                $total += (float) $option->price;
                $snapshot[] = ['group' => $group->name, 'option' => $option->name, 'price' => (float) $option->price];
            }
        }

        return [$snapshot, $total];
    }

    /** Calculate charges from the configured store rates. */
    private function calculateCharges(float $subtotal, float $discount): array
    {
        $base = max(0, $subtotal - $discount);
        $taxRate = max(0, (float) Setting::get('tax_rate', '0'));
        $serviceRate = max(0, (float) Setting::get('service_charge_rate', '0'));
        $service = round($base * $serviceRate / 100, 2);
        $taxIncluded = Setting::get('prices_include_tax', '0') === '1';
        $tax = $taxIncluded
            ? round($base - ($taxRate > 0 ? $base / (1 + $taxRate / 100) : $base), 2)
            : round(($base + $service) * $taxRate / 100, 2);

        return [
            'tax' => $tax,
            'service' => $service,
            'final' => max(0, $base + $service + ($taxIncluded ? 0 : $tax)),
        ];
    }
}
