<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table reservations paid with a deposit (DP). The DP sits in the drawer of
 * the shift that received it until it is applied to the guest's bill,
 * refunded, or forfeited (cancelled late / no-show).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_reservations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('customer_name', 100);
            $table->string('customer_phone', 20);
            $table->unsignedSmallInteger('party_size');
            $table->dateTime('reserved_at');
            $table->foreignId('app_table_id')->nullable()->constrained('app_tables')->nullOnDelete();
            $table->string('table_name', 50); // kept if the table is renamed or removed
            $table->string('notes', 255)->nullable();

            $table->string('status', 20)->default('booked'); // booked, seated, completed, cancelled, no_show
            $table->decimal('deposit_amount', 15, 2);
            $table->string('deposit_method', 10); // cash, qris
            $table->string('deposit_status', 20)->default('held'); // held, applied, refunded, forfeited
            $table->foreignId('deposit_shift_id')->nullable()->constrained('app_shifts')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('app_users')->nullOnDelete();

            $table->timestamp('seated_at')->nullable();
            $table->foreignId('seated_by')->nullable()->constrained('app_users')->nullOnDelete();
            $table->foreignId('app_transaction_id')->nullable()->constrained('app_transactions')->nullOnDelete();

            $table->timestamp('closed_at')->nullable(); // cancelled / no-show / applied
            $table->foreignId('closed_by')->nullable()->constrained('app_users')->nullOnDelete();
            $table->string('cancel_reason', 255)->nullable();
            $table->string('refund_method', 10)->nullable();
            $table->foreignId('refund_shift_id')->nullable()->constrained('app_shifts')->nullOnDelete();

            $table->timestamps();

            $table->index(['app_table_id', 'status', 'reserved_at']);
            $table->index(['status', 'reserved_at']);
            $table->index(['deposit_status', 'closed_at']);
        });

        Schema::table('app_transactions', function (Blueprint $table) {
            // DP from a reservation used to pay this transaction; the guest paid final_amount - deposit_amount.
            $table->decimal('deposit_amount', 15, 2)->default(0)->after('change_amount');
            $table->foreignId('app_reservation_id')->nullable()->after('deposit_amount')
                ->constrained('app_reservations')->nullOnDelete();
        });

        Schema::table('app_shifts', function (Blueprint $table) {
            // Reservation DP received minus DP refunded during the shift.
            $table->decimal('deposit_cash_net', 15, 2)->default(0)->after('total_qris_sales');
            $table->decimal('deposit_qris_net', 15, 2)->default(0)->after('deposit_cash_net');
        });
    }

    public function down(): void
    {
        Schema::table('app_shifts', function (Blueprint $table) {
            $table->dropColumn(['deposit_cash_net', 'deposit_qris_net']);
        });
        Schema::table('app_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('app_reservation_id');
            $table->dropColumn('deposit_amount');
        });
        Schema::dropIfExists('app_reservations');
    }
};
