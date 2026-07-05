<?php

namespace Modules\Invoices\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Invoices\Enums\InvoiceStatus;
use Modules\Invoices\Enums\RecurringFrequency;
use Modules\Invoices\Models\Invoice;
use Modules\Invoices\Models\InvoiceItem;
use Modules\Invoices\Models\RecurringInvoice;

/**
 * Generates invoices from recurring templates and advances their schedule cursor.
 *
 * Ports v1's Cron::recur() + Mdl_invoices_recurring::set_next_recur_date().
 * The advance step is the only idempotency mechanism: once next_recurring_at
 * moves past now, a re-run within the same window produces nothing.
 */
class RecurringInvoiceService
{
    /**
     * Copy the source invoice + items into a fresh invoice, then move the
     * recurring cursor forward by one frequency step.
     */
    public function generate(RecurringInvoice $recurring): Invoice
    {
        return DB::transaction(function () use ($recurring): Invoice {
            $source = $recurring->invoice()->withTrashed()->firstOrFail();

            $invoice = $this->copyInvoice($source);
            $this->copyItems($source, $invoice);
            $this->advanceNextDate($recurring);

            return $invoice;
        });
    }

    /**
     * Push next_recurring_at forward by one frequency step. Persisted immediately
     * so a crash after generation still moves the cursor and prevents duplicates.
     */
    public function advanceNextDate(RecurringInvoice $recurring): void
    {
        $current = $recurring->next_recurring_at ?? Carbon::parse($recurring->start_at);
        $next    = $this->addFrequency($current, $recurring->frequency);

        // Stop the schedule once we've stepped past end_at rather than emit one
        // final generation on the boundary and then keep firing.
        if ($recurring->end_at && $next->gt(Carbon::parse($recurring->end_at))) {
            $recurring->next_recurring_at = null;
        } else {
            $recurring->next_recurring_at = $next;
        }

        $recurring->save();
    }

    private function copyInvoice(Invoice $source): Invoice
    {
        $attributes = $source->getAttributes();

        // Fields that must not survive the copy: PK, soft-delete, per-instance state.
        unset(
            $attributes['id'],
            $attributes['deleted_at'],
            $attributes['invoice_number'], // let numbering assign a fresh one downstream
            $attributes['url_key'],
        );

        $attributes['invoiced_at']     = Carbon::now()->toDateString();
        $attributes['invoice_due_at']  = Carbon::now()->toDateString();
        $attributes['invoice_status']  = InvoiceStatus::DRAFT->value;
        $attributes['is_read_only']    = false;
        $attributes['url_key']         = bin2hex(random_bytes(16));

        $invoice = new Invoice();
        $invoice->forceFill($attributes);
        $invoice->save();

        return $invoice;
    }

    private function copyItems(Invoice $source, Invoice $target): void
    {
        $source->invoiceItems()->get()->each(function (InvoiceItem $item) use ($target): void {
            $attributes = $item->getAttributes();
            unset($attributes['id'], $attributes['invoice_id']);

            $copy = new InvoiceItem();
            $copy->forceFill($attributes);
            $copy->invoice_id = $target->id;
            $copy->save();
        });
    }

    /**
     * Ports v1's set_next_recur_date() strtotime('+1 <frequency>') semantics
     * to Carbon. Kept in one place so the frequency map lives with nothing else.
     */
    private function addFrequency(Carbon $from, RecurringFrequency|string $frequency): Carbon
    {
        $value = $frequency instanceof RecurringFrequency ? $frequency : RecurringFrequency::from($frequency);
        $next  = $from->copy();

        return match ($value) {
            RecurringFrequency::DAILY     => $next->addDay(),
            RecurringFrequency::WEEKLY    => $next->addWeek(),
            RecurringFrequency::MONTHLY   => $next->addMonthNoOverflow(),
            RecurringFrequency::QUARTERLY => $next->addMonthsNoOverflow(3),
            RecurringFrequency::YEARLY    => $next->addYearNoOverflow(),
        };
    }
}
