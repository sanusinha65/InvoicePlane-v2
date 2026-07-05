<?php

namespace Modules\Invoices\Tests\Feature;

use Illuminate\Support\Carbon;
use Modules\Clients\Models\Relation;
use Modules\Core\Models\Numbering;
use Modules\Core\Models\TaxRate;
use Modules\Core\Tests\AbstractCompanyPanelTestCase;
use Modules\Invoices\Console\Commands\GenerateRecurringInvoices;
use Modules\Invoices\Enums\InvoiceStatus;
use Modules\Invoices\Enums\RecurringFrequency;
use Modules\Invoices\Models\Invoice;
use Modules\Invoices\Models\InvoiceItem;
use Modules\Invoices\Models\RecurringInvoice;
use Modules\Products\Models\Product;
use Modules\Products\Models\ProductCategory;
use Modules\Products\Models\ProductUnit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(GenerateRecurringInvoices::class)]
class GenerateRecurringInvoicesTest extends AbstractCompanyPanelTestCase
{
    #[Test]
    #[Group('recurring')]
    public function it_generates_a_new_invoice_when_next_recurring_at_is_due(): void
    {
        /* Arrange */
        $source     = $this->makeSourceInvoice();
        $sourceItem = $source->invoiceItems()->count();
        $this->assertGreaterThan(0, $sourceItem, 'source invoice must have items for the copy assertion to mean anything');

        $recurring = RecurringInvoice::query()->forceCreate([
            'company_id'        => $this->company->id,
            'invoice_id'        => $source->id,
            'numbering_id'      => null,
            'frequency'         => RecurringFrequency::MONTHLY->value,
            'start_at'          => Carbon::now()->subMonth()->toDateString(),
            'end_at'            => Carbon::now()->addYear()->toDateString(),
            'next_recurring_at' => Carbon::now()->subDay(), // due yesterday
        ]);

        $countBefore = Invoice::query()->withoutGlobalScopes()->count();

        /* Act */
        $exitCode = $this->artisan('invoices:generate-recurring')->run();

        /* Assert */
        $this->assertSame(0, $exitCode, 'command should succeed');

        $countAfter = Invoice::query()->withoutGlobalScopes()->count();
        $this->assertSame($countBefore + 1, $countAfter, 'exactly one new invoice should be generated');

        $generated = Invoice::query()
            ->withoutGlobalScopes()
            ->where('id', '!=', $source->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($this->company->id, (int) $generated->company_id);
        $this->assertSame($source->customer_id, $generated->customer_id);
        $this->assertSame(InvoiceStatus::DRAFT->value, $generated->invoice_status);
        $this->assertSame(Carbon::now()->toDateString(), $generated->invoiced_at?->toDateString());
        $this->assertNotSame($source->url_key, $generated->url_key, 'url_key must be fresh per invoice');
        $this->assertNull($generated->invoice_number, 'number is assigned downstream, copy leaves it blank');

        $this->assertSame(
            $sourceItem,
            InvoiceItem::query()->where('invoice_id', $generated->id)->count(),
            'every item on the source invoice should be copied'
        );

        // Cursor advanced by one month from the previous next_recurring_at (yesterday).
        $recurring->refresh();
        $this->assertNotNull($recurring->next_recurring_at);
        $this->assertSame(
            Carbon::now()->subDay()->addMonthNoOverflow()->toDateTimeString(),
            $recurring->next_recurring_at->toDateTimeString()
        );
    }

    #[Test]
    #[Group('recurring')]
    public function a_second_run_on_the_same_day_produces_no_duplicate(): void
    {
        /* Arrange */
        $source = $this->makeSourceInvoice();

        RecurringInvoice::query()->forceCreate([
            'company_id'        => $this->company->id,
            'invoice_id'        => $source->id,
            'numbering_id'      => null,
            'frequency'         => RecurringFrequency::MONTHLY->value,
            'start_at'          => Carbon::now()->subMonth()->toDateString(),
            'end_at'            => Carbon::now()->addYear()->toDateString(),
            'next_recurring_at' => Carbon::now()->subDay(),
        ]);

        $countBefore = Invoice::query()->withoutGlobalScopes()->count();

        /* Act — run twice back-to-back, no time change in between */
        $this->artisan('invoices:generate-recurring')->assertSuccessful();
        $this->artisan('invoices:generate-recurring')->assertSuccessful();

        /* Assert — only one new invoice; the second run finds nothing due */
        $countAfter = Invoice::query()->withoutGlobalScopes()->count();
        $this->assertSame(
            $countBefore + 1,
            $countAfter,
            'second same-day run must not duplicate: cursor should already be past now'
        );
    }

    /**
     * Build a company-scoped invoice with items so we have something to copy from.
     * Mirrors the arrangement pattern in InvoicesTest so future edits track together.
     */
    private function makeSourceInvoice(): Invoice
    {
        $customer   = Relation::factory()->for($this->company)->customer()->create();
        $numbering  = Numbering::factory()->for($this->company)->create();
        $taxRate    = TaxRate::factory()->for($this->company)->create();
        $category   = ProductCategory::factory()->for($this->company)->create();
        $unit       = ProductUnit::factory()->for($this->company)->create();
        Product::factory()->for($this->company)->create([
            'category_id'   => $category->id,
            'unit_id'       => $unit->id,
            'tax_rate_id'   => $taxRate->id,
            'tax_rate_2_id' => null,
        ]);

        return Invoice::factory()
            ->for($this->company)
            ->create([
                'customer_id'     => $customer->id,
                'numbering_id'    => $numbering->id,
                'user_id'         => $this->user->id,
                'invoice_number'  => 'INV-SOURCE-0001',
                'invoice_status'  => InvoiceStatus::SENT->value,
                'invoiced_at'     => Carbon::now()->subMonth()->toDateString(),
                'invoice_due_at'  => Carbon::now()->subMonth()->addDays(30)->toDateString(),
            ]);
    }
}
