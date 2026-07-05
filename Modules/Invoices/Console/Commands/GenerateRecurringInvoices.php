<?php

namespace Modules\Invoices\Console\Commands;

use Illuminate\Console\Command;
use Modules\Invoices\Models\RecurringInvoice;
use Modules\Invoices\Services\RecurringInvoiceService;
use Throwable;

/**
 * Ports v1's Cron::recur(): find every recurring schedule whose next run is due,
 * generate the invoice, advance the cursor. Safe to run repeatedly — the cursor
 * advance is the idempotency guarantee, matching v1's behavior.
 */
class GenerateRecurringInvoices extends Command
{
    protected $signature = 'invoices:generate-recurring';

    protected $description = 'Generate invoices from every due recurring schedule.';

    public function handle(RecurringInvoiceService $service): int
    {
        $generated = 0;
        $failed    = 0;

        RecurringInvoice::query()
            ->withoutGlobalScopes()
            ->due()
            ->with('invoice')
            ->cursor()
            ->each(function (RecurringInvoice $recurring) use ($service, &$generated, &$failed): void {
                try {
                    $invoice = $service->generate($recurring);
                    $generated++;
                    $this->info("Generated invoice #{$invoice->id} from recurring #{$recurring->id}");
                } catch (Throwable $e) {
                    $failed++;
                    // One broken schedule shouldn't kill the whole run — log and continue.
                    $this->error("Failed to generate from recurring #{$recurring->id}: {$e->getMessage()}");
                    report($e);
                }
            });

        $this->line("Done. Generated: {$generated}, failed: {$failed}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
