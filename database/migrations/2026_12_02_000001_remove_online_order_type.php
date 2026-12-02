<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The cafe only serves dine-in and take-away. Past "online" orders become
 * take-away; the platform name is kept as the customer name when none was
 * entered, so those receipts stay recognisable.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('app_transactions')
            ->where('order_type', 'online')
            ->whereNull('customer_name')
            ->whereNotNull('online_platform')
            ->update(['customer_name' => DB::raw('online_platform')]);

        DB::table('app_transactions')
            ->where('order_type', 'online')
            ->update(['order_type' => 'take_away']);

        Schema::table('app_transactions', function (Blueprint $table) {
            $table->dropColumn('online_platform');
        });
    }

    public function down(): void
    {
        Schema::table('app_transactions', function (Blueprint $table) {
            $table->string('online_platform', 30)->nullable()->after('source');
        });
    }
};
