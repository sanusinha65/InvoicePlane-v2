<?php

namespace Modules\Invoices\Console\Commands;

use Illuminate\Console\Command;
use Modules\Invoices\Services\RecurringInvoiceService;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'invoices:generate-recurring')]
class GenerateRecurringInvoicesCommand extends Command
{
    protected $signature = 'invoices:generate-recurring';

    protected $description = 'Generate invoices from due recurring invoice schedules';

    public function handle(RecurringInvoiceService $service): int
    {
        $count = $service->generateDueInvoices();

        $this->info("Generated {$count} recurring invoice(s).");

        return self::SUCCESS;
    }
}
