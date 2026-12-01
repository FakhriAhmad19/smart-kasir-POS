<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The app timezone moves from UTC to Asia/Jakarta (WIB, UTC+7, no DST).
 * Laravel writes wall-clock times in the app timezone, so every timestamp
 * saved so far is 7 hours behind local time. Shift them once so old sales
 * land on the right business day in reports, shifts and queue numbers.
 * Date-only columns (e.g. expense_date) were typed by people in local time
 * and are left alone.
 */
return new class extends Migration
{
    private const HOURS = 7;

    public function up(): void
    {
        $this->shift(self::HOURS);
    }

    public function down(): void
    {
        $this->shift(-self::HOURS);
    }

    private function shift(int $hours): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return; // Tests run on a fresh in-memory SQLite database: nothing to shift.
        }

        $columns = DB::select(
            "SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE IN ('datetime', 'timestamp')"
        );

        foreach (collect($columns)->groupBy('t') as $table => $cols) {
            $sets = $cols->map(fn ($col) => "`{$col->c}` = `{$col->c}` + INTERVAL {$hours} HOUR")->join(', ');
            DB::statement("UPDATE `{$table}` SET {$sets}");
        }
    }
};
