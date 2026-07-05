<?php

namespace Modules\Invoices\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Modules\Core\Models\Numbering;
use Modules\Core\Traits\BelongsToCompany;
use Modules\Invoices\Database\Factories\RecurringInvoiceFactory;
use Modules\Invoices\Enums\RecurringFrequency;

/**
 * @property int                               $id
 * @property int                               $company_id
 * @property int                               $invoice_id
 * @property int|null                          $numbering_id
 * @property RecurringFrequency                $frequency
 * @property Carbon                            $start_at
 * @property Carbon|null                       $end_at
 * @property Carbon|null                       $next_recurring_at
 * @property Collection|RecurringInvoiceItem[] $recurringInvoiceItems
 */
class RecurringInvoice extends Model
{
    use BelongsToCompany;
    use HasFactory;

    public $timestamps = false;

    protected $casts = [
        'frequency'         => RecurringFrequency::class,
        'start_at'          => 'date',
        'end_at'            => 'date',
        'next_recurring_at' => 'date',
    ];

    protected $guarded = [];

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */
    public function activities(): ?MorphMany
    {
        // return $this->morphMany(Activity::class, 'audit');
        return null;
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function numbering(): BelongsTo
    {
        return $this->belongsTo(Numbering::class);
    }

    // This and items() are the exact same. This is added to appease the IDE gods
    // and the fact that Laravel has a protected items property.
    public function recurringInvoiceItems(): HasMany
    {
        return $this->hasMany(RecurringInvoiceItem::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    /**
     * Records whose next_recurring_at is on or before today and whose end_at
     * has not passed (or is null, meaning indefinite).
     *
     * Uses withoutGlobalScopes() so this works from console commands with no
     * authenticated user or tenant context.
     */
    public function scopeDue(Builder $query): Builder
    {
        return $query->withoutGlobalScopes()
            ->whereNotNull('next_recurring_at')
            ->whereDate('next_recurring_at', '<=', now()->toDateString())
            ->where(function (Builder $q): void {
                $q->whereNull('end_at')
                    ->orWhereDate('end_at', '>=', now()->toDateString());
            });
    }

    /*
    |--------------------------------------------------------------------------
    | Factory
    |--------------------------------------------------------------------------
    */
    protected static function newFactory(): Factory
    {
        return RecurringInvoiceFactory::new();
    }
}
