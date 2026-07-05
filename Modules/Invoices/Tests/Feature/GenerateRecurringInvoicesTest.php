<?php

namespace Modules\Invoices\Tests\Feature;

use Illuminate\Support\Carbon;
use Modules\Core\Models\User;
use Modules\Core\Tests\AbstractCompanyPanelTestCase;
use Modules\Invoices\Enums\RecurringFrequency;
use Modules\Invoices\Models\Invoice;
use Modules\Invoices\Models\InvoiceItem;
use Modules\Invoices\Models\RecurringInvoice;
use Modules\Invoices\Services\RecurringInvoiceService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(RecurringInvoiceService::class)]
class GenerateRecurringInvoicesTest extends AbstractCompanyPanelTestCase
{
    protected User $user;

    private function makeRecurring(array $overrides = []): RecurringInvoice
    {
        $source = Invoice::factory()->for($this->company)->create();

        // Guarantee the source carries line items (the Invoice factory's afterCreating
        // only seeds items when products already exist for the company).
        InvoiceItem::factory()->count(3)->for($source, 'invoice')->create([
            'company_id' => $this->company->id,
            'item_name'  => 'Recurring line',
        ]);

        return RecurringInvoice::query()->create(array_merge([
            'company_id'        => $this->company->id,
            'invoice_id'        => $source->id,
            'frequency'         => RecurringFrequency::MONTHLY->value,
            'start_at'          => now()->toDateString(),
            'end_at'            => now()->addYear()->toDateString(),
            'next_recurring_at' => now()->toDateString(),
        ], $overrides));
    }

    #[Test]
    #[Group('recurring')]
    public function it_generates_a_new_invoice_when_due(): void
    {
        $recurring = $this->makeRecurring();
        $sourceId  = $recurring->invoice_id;

        $before = Invoice::query()->withoutGlobalScopes()->count();

        $created = app(RecurringInvoiceService::class)->generateDue(now());

        $this->assertSame(1, $created);
        $this->assertSame($before + 1, Invoice::query()->withoutGlobalScopes()->count());

        $new = Invoice::query()
            ->withoutGlobalScopes()
            ->where('id', '!=', $sourceId)
            ->latest('id')
            ->firstOrFail();

        // Dated at the cursor, and carries the source's line items.
        $this->assertEquals(now()->toDateString(), $new->invoiced_at->toDateString());
        $this->assertGreaterThan(0, $new->invoiceItems()->count());

        // Cursor advanced one month, so the record is no longer due today.
        $recurring->refresh();
        $this->assertEquals(
            now()->addMonth()->toDateString(),
            $recurring->next_recurring_at->toDateString()
        );
    }

    #[Test]
    #[Group('recurring')]
    public function it_does_not_duplicate_on_second_run_same_day(): void
    {
        $this->makeRecurring();

        $service = app(RecurringInvoiceService::class);

        $firstRun  = $service->generateDue(now());
        $secondRun = $service->generateDue(now());

        $this->assertSame(1, $firstRun);
        $this->assertSame(0, $secondRun);
    }

    #[Test]
    #[Group('recurring')]
    public function it_skips_records_past_their_end_at(): void
    {
        // Cursor is due, but the schedule ended yesterday.
        $this->makeRecurring([
            'end_at' => now()->subDay()->toDateString(),
        ]);

        $created = app(RecurringInvoiceService::class)->generateDue(now());

        $this->assertSame(0, $created);
    }

    #[Test]
    #[Group('recurring')]
    public function it_generates_via_the_artisan_command(): void
    {
        $this->makeRecurring();

        $before = Invoice::query()->withoutGlobalScopes()->count();

        $this->artisan('invoices:generate-recurring')
            ->assertSuccessful();

        $this->assertSame($before + 1, Invoice::query()->withoutGlobalScopes()->count());
    }
}
