<?php

namespace Modules\Invoices\Tests\Feature;

use Modules\Core\Tests\AbstractCompanyPanelTestCase;
use Modules\Invoices\Enums\InvoiceStatus;
use Modules\Invoices\Enums\RecurringFrequency;
use Modules\Invoices\Models\Invoice;
use Modules\Invoices\Models\RecurringInvoice;
use Modules\Invoices\Services\RecurringInvoiceService;
use PHPUnit\Framework\Attributes\Test;

class RecurringInvoiceGenerationTest extends AbstractCompanyPanelTestCase
{
    private RecurringInvoiceService $service;

    protected function setUp(): void
    {
        parent::setUp();
        // Time is frozen to 2026-01-01 by AbstractCompanyPanelTestCase
        $this->service = app(RecurringInvoiceService::class);
    }

    #[Test]
    public function it_generates_invoice_on_due_date(): void
    {
        /* Arrange */
        $source = $this->createSourceInvoice();

        RecurringInvoice::withoutGlobalScopes()->create([
            'company_id'        => $this->company->id,
            'invoice_id'        => $source->id,
            'frequency'         => RecurringFrequency::MONTHLY->value,
            'start_at'          => '2025-12-01',
            'next_recurring_at' => '2026-01-01', // today
            'end_at'            => null,
        ]);

        /* Act */
        $count = $this->service->generateDueInvoices();

        /* Assert */
        $this->assertSame(1, $count);

        $generated = Invoice::withoutGlobalScopes()
            ->where('company_id', $this->company->id)
            ->where('id', '!=', $source->id)
            ->first();

        $this->assertNotNull($generated);
        $this->assertEquals(InvoiceStatus::DRAFT, $generated->invoice_status);
        $this->assertEquals('2026-01-01', $generated->invoiced_at->toDateString());
        $this->assertEquals($source->customer_id, $generated->customer_id);
        $this->assertEquals($source->invoice_total, $generated->invoice_total);

        // Items were cloned
        $this->assertCount(
            $source->invoiceItems()->count(),
            $generated->invoiceItems()->get()
        );

        // next_recurring_at advanced by one month
        $recurring = RecurringInvoice::withoutGlobalScopes()->first();
        $this->assertEquals('2026-02-01', $recurring->next_recurring_at->toDateString());
    }

    #[Test]
    public function it_does_not_duplicate_on_second_run(): void
    {
        /* Arrange */
        $source = $this->createSourceInvoice();

        RecurringInvoice::withoutGlobalScopes()->create([
            'company_id'        => $this->company->id,
            'invoice_id'        => $source->id,
            'frequency'         => RecurringFrequency::MONTHLY->value,
            'start_at'          => '2025-12-01',
            'next_recurring_at' => '2026-01-01',
            'end_at'            => null,
        ]);

        /* Act */
        $first  = $this->service->generateDueInvoices();
        $second = $this->service->generateDueInvoices();

        /* Assert */
        $this->assertSame(1, $first);
        $this->assertSame(0, $second);

        $generatedCount = Invoice::withoutGlobalScopes()
            ->where('company_id', $this->company->id)
            ->where('id', '!=', $source->id)
            ->count();

        $this->assertSame(1, $generatedCount);
    }

    #[Test]
    public function it_skips_recurring_invoice_past_end_date(): void
    {
        /* Arrange */
        $source = $this->createSourceInvoice();

        RecurringInvoice::withoutGlobalScopes()->create([
            'company_id'        => $this->company->id,
            'invoice_id'        => $source->id,
            'frequency'         => RecurringFrequency::MONTHLY->value,
            'start_at'          => '2025-01-01',
            'next_recurring_at' => '2026-01-01',
            'end_at'            => '2025-12-31', // yesterday
        ]);

        /* Act */
        $count = $this->service->generateDueInvoices();

        /* Assert */
        $this->assertSame(0, $count);
    }

    #[Test]
    public function it_skips_recurring_invoice_not_yet_due(): void
    {
        /* Arrange */
        $source = $this->createSourceInvoice();

        RecurringInvoice::withoutGlobalScopes()->create([
            'company_id'        => $this->company->id,
            'invoice_id'        => $source->id,
            'frequency'         => RecurringFrequency::MONTHLY->value,
            'start_at'          => '2025-12-01',
            'next_recurring_at' => '2026-01-15', // future
            'end_at'            => null,
        ]);

        /* Act */
        $count = $this->service->generateDueInvoices();

        /* Assert */
        $this->assertSame(0, $count);
    }

    #[Test]
    public function it_runs_via_artisan_command(): void
    {
        /* Arrange */
        $source = $this->createSourceInvoice();

        RecurringInvoice::withoutGlobalScopes()->create([
            'company_id'        => $this->company->id,
            'invoice_id'        => $source->id,
            'frequency'         => RecurringFrequency::DAILY->value,
            'start_at'          => '2026-01-01',
            'next_recurring_at' => '2026-01-01',
            'end_at'            => null,
        ]);

        /* Act & Assert */
        $this->artisan('invoices:generate-recurring')
            ->expectsOutput('Generated 1 recurring invoice(s).')
            ->assertExitCode(0);

        $generatedCount = Invoice::withoutGlobalScopes()
            ->where('company_id', $this->company->id)
            ->where('id', '!=', $source->id)
            ->count();

        $this->assertSame(1, $generatedCount);
    }

    /**
     * Create a source invoice with items for the test company.
     */
    private function createSourceInvoice(): Invoice
    {
        return Invoice::factory()
            ->for($this->company)
            ->create([
                'user_id'        => $this->user->id,
                'invoice_number' => 'SRC-001',
                'invoice_status' => InvoiceStatus::SENT->value,
            ]);
    }
}
