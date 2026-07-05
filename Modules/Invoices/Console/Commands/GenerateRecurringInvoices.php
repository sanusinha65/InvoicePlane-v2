<?php

namespace Modules\Invoices\Console\Commands;

use Illuminate\Console\Command;
use Modules\Invoices\Services\RecurringInvoiceService;

class GenerateRecurringInvoices extends Command
{
    protected $signature = 'invoices:generate-recurring';

    protected $description = 'Generate invoices for all due recurring invoice schedules';

    public function handle(RecurringInvoiceService $service): int
    {
        $count = $service->generateDue(now());

        $this->info("Generated {$count} recurring invoice(s).");

        return self::SUCCESS;
    }
}
