<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('recurring_invoices', function (Blueprint $table): void {
            // Moving cursor advanced by set_next_recur_date() after every generation.
            // Ports v1's ip_invoices_recurring.recur_next_date. Nullable so we can pause
            // a schedule by clearing the column.
            $table->dateTime('next_recurring_at')->nullable()->after('start_at')->index();
        });

        // Backfill existing rows so any pre-existing schedules stay due-consistent:
        // first run happens at start_at, then advances from there.
        DB::table('recurring_invoices')
            ->whereNull('next_recurring_at')
            ->update(['next_recurring_at' => DB::raw('start_at')]);
    }

    public function down(): void
    {
        Schema::table('recurring_invoices', function (Blueprint $table): void {
            $table->dropIndex(['next_recurring_at']);
            $table->dropColumn('next_recurring_at');
        });
    }
};
