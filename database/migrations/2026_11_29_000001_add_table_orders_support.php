<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Orders placed from a table: by a waiter or by the guest scanning the
 * table's QR code. Such orders are open bills paid later at the cashier.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_tables', function (Blueprint $table) {
            // Secret part of the table's self-order URL printed as a QR code.
            $table->string('qr_token', 40)->nullable()->unique()->after('name');
        });

        DB::table('app_tables')->whereNull('qr_token')->orderBy('id')->each(function ($row) {
            DB::table('app_tables')->where('id', $row->id)->update(['qr_token' => Str::random(32)]);
        });

        Schema::table('app_transactions', function (Blueprint $table) {
            // kasir | waiter | qr — where the order was entered.
            $table->string('source', 20)->default('kasir')->after('order_type');
            // A guest's QR order has no staff user until a cashier takes payment.
            $table->foreignId('app_user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('app_transactions', function (Blueprint $table) {
            $table->dropColumn('source');
        });

        Schema::table('app_tables', function (Blueprint $table) {
            $table->dropUnique(['qr_token']);
            $table->dropColumn('qr_token');
        });
    }
};
