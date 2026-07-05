<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if ( ! Schema::hasColumn('recurring_invoices', 'next_recurring_at')) {
            Schema::table('recurring_invoices', function (Blueprint $table): void {
                $table->date('next_recurring_at')->nullable()->after('end_at');
            });
        }

        // Seed the cursor for any pre-existing records so they become due-eligible.
        DB::table('recurring_invoices')
            ->whereNull('next_recurring_at')
            ->update(['next_recurring_at' => DB::raw('start_at')]);
    }

    public function down(): void
    {
        Schema::table('recurring_invoices', function (Blueprint $table): void {
            $table->dropColumn('next_recurring_at');
        });
    }
};
