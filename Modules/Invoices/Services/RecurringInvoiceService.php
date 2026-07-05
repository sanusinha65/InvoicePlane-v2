<?php

namespace Modules\Invoices\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Services\BaseService;
use Modules\Invoices\Enums\InvoiceStatus;
use Modules\Invoices\Models\Invoice;
use Modules\Invoices\Models\RecurringInvoice;

class RecurringInvoiceService extends BaseService
{
    public function model(): string
    {
        return RecurringInvoice::class;
    }

    /**
     * Generate a fresh invoice for every recurring record that is due as of $asOf.
     *
     * Ports v1's Cron::recur(). Runs company-agnostic (bypasses tenant scoping) so a
     * single scheduled run covers every company. Returns the number of invoices created.
     */
    public function generateDue(?Carbon $asOf = null): int
    {
        $asOf = $asOf ?? now();

        $due = RecurringInvoice::query()
            ->withoutGlobalScopes()
            ->due($asOf)
            ->get();

        $generated = 0;

        foreach ($due as $recurring) {
            DB::transaction(function () use ($recurring, $asOf): void {
                $this->generateOne($recurring, $asOf);
            });

            $generated++;
        }

        return $generated;
    }

    /**
     * Clone the source invoice (with items) into a new draft invoice dated at the
     * record's next_recurring_at, then advance the cursor by one frequency period.
     *
     * Advancing next_recurring_at is the sole idempotency mechanism: after it moves
     * past $asOf the record is no longer due, so a second run the same day is a no-op.
     */
    public function generateOne(RecurringInvoice $recurring, Carbon $asOf): Invoice
    {
        /** @var Invoice $source */
        $source = Invoice::query()
            ->withoutGlobalScopes()
            ->with('invoiceItems')
            ->findOrFail($recurring->invoice_id);

        $invoicedAt = $recurring->next_recurring_at->copy();
        $dueAt      = $this->deriveDueDate($source, $invoicedAt);

        $invoice = Invoice::query()->create([
            'company_id'               => $recurring->company_id,
            'customer_id'              => $source->customer_id,
            'numbering_id'             => $recurring->numbering_id ?? $source->numbering_id,
            'user_id'                  => $source->user_id,
            'invoice_number'           => null,
            'invoice_status'           => InvoiceStatus::DRAFT->value,
            'invoice_sign'             => $source->invoice_sign ?? '1',
            'invoiced_at'              => $invoicedAt,
            'invoice_due_at'           => $dueAt,
            'invoice_discount_amount'  => $source->invoice_discount_amount ?? 0,
            'invoice_discount_percent' => $source->invoice_discount_percent ?? 0,
            'item_tax_total'           => $source->item_tax_total ?? 0,
            'invoice_item_subtotal'    => $source->invoice_item_subtotal ?? 0,
            'invoice_tax_total'        => $source->invoice_tax_total ?? 0,
            'invoice_total'            => $source->invoice_total ?? 0,
            'invoice_password'         => $source->invoice_password ?? null,
            'url_key'                  => Str::random(32),
            'is_read_only'             => false,
            'template'                 => $source->template ?? null,
            'summary'                  => $source->summary ?? null,
            'terms'                    => $source->terms ?? null,
            'footer'                   => $source->footer ?? null,
        ]);

        foreach ($source->invoiceItems as $item) {
            $invoice->invoiceItems()->create([
                'company_id'      => $invoice->company_id,
                'product_id'      => $item->product_id,
                'task_id'         => $item->task_id,
                'product_unit_id' => $item->product_unit_id,
                'item_name'       => $item->item_name,
                'quantity'        => $item->quantity,
                'price'           => $item->price,
                'discount'        => $item->discount ?? 0,
                'subtotal'        => $item->subtotal ?? 0,
                'tax_1'           => $item->tax_1 ?? 0,
                'tax_2'           => $item->tax_2 ?? 0,
                'tax_total'       => $item->tax_total ?? 0,
                'total'           => $item->total ?? 0,
                'tax_rate_id'     => $item->tax_rate_id,
                'tax_rate_2_id'   => $item->tax_rate_2_id,
                'display_order'   => $item->display_order,
                'description'     => $item->description,
            ]);
        }

        $recurring->next_recurring_at = $recurring->frequency->advance($recurring->next_recurring_at);
        $recurring->save();

        return $invoice;
    }

    /**
     * Preserve the source invoice's due-date offset (due_at - invoiced_at) when set,
     * otherwise fall back to the new invoice date.
     */
    private function deriveDueDate(Invoice $source, Carbon $invoicedAt): Carbon
    {
        if ($source->invoiced_at && $source->invoice_due_at) {
            $offsetDays = $source->invoiced_at->diffInDays($source->invoice_due_at, false);

            return $invoicedAt->copy()->addDays((int) $offsetDays);
        }

        return $invoicedAt->copy();
    }
}
