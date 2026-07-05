<?php

namespace Modules\Invoices\Observers;

use Modules\Invoices\Models\RecurringInvoice;

class RecurringInvoiceObserver
{
    /**
     * Handle the RecurringInvoice "creating" event.
     *
     * Default next_recurring_at to start_at when not explicitly set.
     */
    public function creating(RecurringInvoice $recurringInvoice): void
    {
        if ($recurringInvoice->next_recurring_at === null && $recurringInvoice->start_at !== null) {
            $recurringInvoice->next_recurring_at = $recurringInvoice->start_at;
        }
    }

    /**
     * Handle the RecurringInvoice "created" event.
     */
    public function created(RecurringInvoice $recurringInvoice): void {}

    /**
     * Handle the RecurringInvoice "updated" event.
     */
    public function updated(RecurringInvoice $recurringInvoice): void {}

    /**
     * Handle the RecurringInvoice "deleted" event.
     */
    public function deleted(RecurringInvoice $recurringInvoice): void {}

    /**
     * Handle the RecurringInvoice "restored" event.
     */
    public function restored(RecurringInvoice $recurringInvoice): void {}

    /**
     * Handle the RecurringInvoice "force deleted" event.
     */
    public function forceDeleted(RecurringInvoice $recurringInvoice): void {}

    /*public static function boot(): void
    {
        parent::boot();

        static::creating(function ($recurringInvoice): void {
            event(new RecurringInvoiceCreating($recurringInvoice));
        });

        static::created(function ($recurringInvoice): void {
            event(new RecurringInvoiceCreated($recurringInvoice));
        });

        static::deleted(function ($recurringInvoice): void {
            event(new RecurringInvoiceDeleted($recurringInvoice));
        });
    }*/
}
