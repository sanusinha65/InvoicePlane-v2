<?php

namespace Modules\Invoices\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Core\Services\BaseService;
use Modules\Invoices\Enums\InvoiceStatus;
use Modules\Invoices\Models\Invoice;
use Modules\Invoices\Models\RecurringInvoice;
use Modules\Invoices\Support\InvoiceNumberGenerator;
use Throwable;

class RecurringInvoiceService extends BaseService
{
    public function model(): string
    {
        return RecurringInvoice::class;
    }

    /**
     * Find all due recurring invoices and generate a new invoice for each.
     *
     * Returns the number of invoices generated.
     */
    public function generateDueInvoices(): int
    {
        $dueRecurrings = RecurringInvoice::due()
            ->with('invoice.invoiceItems')
            ->get();

        $count = 0;

        foreach ($dueRecurrings as $recurring) {
            try {
                DB::transaction(function () use ($recurring, &$count): void {
                    $invoice = $this->generateInvoice($recurring);

                    if ($invoice !== null) {
                        $count++;
                        Log::info('Generated recurring invoice', [
                            'recurring_invoice_id' => $recurring->id,
                            'new_invoice_id'       => $invoice->id,
                            'company_id'           => $invoice->company_id,
                        ]);
                    }
                });
            } catch (Throwable $e) {
                Log::error('Failed to generate recurring invoice', [
                    'recurring_invoice_id' => $recurring->id,
                    'error'                => $e->getMessage(),
                ]);
            }
        }

        return $count;
    }

    /**
     * Clone the source invoice (with items) into a new draft invoice,
     * then advance next_recurring_at.
     */
    private function generateInvoice(RecurringInvoice $recurring): ?Invoice
    {
        $source = $recurring->invoice;

        if ($source === null) {
            Log::warning('Source invoice missing or soft-deleted for recurring invoice', [
                'recurring_invoice_id' => $recurring->id,
                'invoice_id'           => $recurring->invoice_id,
            ]);

            return null;
        }

        $invoiceNumber = $this->generateInvoiceNumber($recurring);

        $invoice = Invoice::withoutGlobalScopes()->create([
            'company_id'               => $source->company_id,
            'customer_id'              => $source->customer_id,
            'numbering_id'             => $recurring->numbering_id ?? $source->numbering_id,
            'user_id'                  => $source->user_id,
            'invoice_number'           => $invoiceNumber,
            'invoice_status'           => InvoiceStatus::DRAFT->value,
            'invoice_sign'             => $source->invoice_sign,
            'invoiced_at'              => now()->toDateString(),
            'invoice_due_at'           => now()->toDateString(),
            'invoice_discount_amount'  => $source->invoice_discount_amount,
            'invoice_discount_percent' => $source->invoice_discount_percent,
            'item_tax_total'           => $source->item_tax_total,
            'invoice_item_subtotal'    => $source->invoice_item_subtotal,
            'invoice_tax_total'        => $source->invoice_tax_total,
            'invoice_total'            => $source->invoice_total,
            'invoice_password'         => null,
            'url_key'                  => Str::random(32),
            'is_read_only'             => false,
            'template'                 => $source->template,
            'summary'                  => $source->summary,
            'terms'                    => $source->terms,
            'footer'                   => $source->footer,
        ]);

        foreach ($source->invoiceItems as $item) {
            $invoice->invoiceItems()->create([
                'company_id'      => $source->company_id,
                'product_id'      => $item->product_id,
                'product_unit_id' => $item->product_unit_id,
                'item_name'       => $item->item_name,
                'quantity'        => $item->quantity,
                'price'           => $item->price,
                'discount'        => $item->discount,
                'subtotal'        => $item->subtotal,
                'tax_1'           => $item->tax_1,
                'tax_2'           => $item->tax_2,
                'tax_total'       => $item->tax_total,
                'total'           => $item->total,
                'description'     => $item->description,
                'display_order'   => $item->display_order,
                'tax_rate_id'     => $item->tax_rate_id,
                'tax_rate_2_id'   => $item->tax_rate_2_id,
            ]);
        }

        $this->advanceNextRecurringAt($recurring);

        return $invoice;
    }

    /**
     * Generate an invoice number using the project's numbering scheme.
     * Falls back to null if no scheme is configured (the Invoice model allows null numbers).
     */
    private function generateInvoiceNumber(RecurringInvoice $recurring): ?string
    {
        $numberingId = $recurring->numbering_id ?? $recurring->invoice?->numbering_id;

        if ($numberingId === null) {
            return null;
        }

        $generator = new InvoiceNumberGenerator($recurring->company_id);

        return $generator->forNumberingId($numberingId)->generate();
    }

    /**
     * Advance next_recurring_at by the recurring frequency.
     * This is the idempotency mechanism: after advancing, the record is no
     * longer "due" on the same day.
     */
    private function advanceNextRecurringAt(RecurringInvoice $recurring): void
    {
        RecurringInvoice::withoutGlobalScopes()
            ->where('id', $recurring->id)
            ->update([
                'next_recurring_at' => $recurring->frequency->advanceDate($recurring->next_recurring_at),
            ]);
    }
}
