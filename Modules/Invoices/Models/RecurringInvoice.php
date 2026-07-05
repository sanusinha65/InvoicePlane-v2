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
use Modules\Core\Models\Company;
use Modules\Core\Models\Numbering;
use Modules\Core\Traits\BelongsToCompany;
use Modules\Invoices\Enums\RecurringFrequency;

/**
 * @property int                               $id
 * @property int                               $company_id
 * @property int                               $invoice_id
 * @property int|null                          $numbering_id
 * @property RecurringFrequency|string         $frequency
 * @property Carbon                            $start_at
 * @property Carbon|null                       $end_at
 * @property Carbon|null                       $next_recurring_at
 * @property Company                           $company
 * @property Invoice                           $invoice
 * @property Numbering|null                    $numbering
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
        'next_recurring_at' => 'datetime',
    ];

    protected $guarded = [];

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */
    public function activities(): ?MorphMany
    {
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
     * Records whose next generation is due now and whose schedule has not ended.
     *
     * Ports Mdl_invoices_recurring::active() from v1: rows with a moving cursor at
     * or before now, and no end_at or an end_at not yet reached.
     */
    public function scopeDue(Builder $query): Builder
    {
        return $query
            ->whereNotNull('next_recurring_at')
            ->where('next_recurring_at', '<=', Carbon::now())
            ->where(function (Builder $q): void {
                $q->whereNull('end_at')
                    ->orWhere('end_at', '>=', Carbon::now()->toDateString());
            });
    }

    /*
    |--------------------------------------------------------------------------
    | Factory
    |--------------------------------------------------------------------------
    */
    protected static function newFactory(): ?Factory
    {
        return null;
    }
}
