<?php

namespace Modules\Invoices\Enums;

use Illuminate\Support\Carbon;
use Modules\Core\Contracts\LabeledEnum;

enum RecurringFrequency: string implements LabeledEnum
{
    case DAILY     = 'daily';
    case WEEKLY    = 'weekly';
    case MONTHLY   = 'monthly';
    case QUARTERLY = 'quarterly';
    case YEARLY    = 'yearly';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::DAILY     => 'Daily',
            self::WEEKLY    => 'Weekly',
            self::MONTHLY   => 'Monthly',
            self::YEARLY    => 'Yearly',
            self::QUARTERLY => 'Quarterly',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::DAILY     => 'gray',
            self::WEEKLY    => 'info',
            self::MONTHLY   => 'success',
            self::YEARLY    => 'warning',
            self::QUARTERLY => 'yellow',
        };
    }

    /**
     * Advance a date by one period of this frequency.
     *
     * Ports v1's set_next_recur_date() switch. Used to move a recurring
     * invoice's next_recurring_at cursor forward after each generation.
     */
    public function advance(Carbon $date): Carbon
    {
        return match ($this) {
            self::DAILY     => $date->copy()->addDay(),
            self::WEEKLY    => $date->copy()->addWeek(),
            self::MONTHLY   => $date->copy()->addMonth(),
            self::QUARTERLY => $date->copy()->addMonths(3),
            self::YEARLY    => $date->copy()->addYear(),
        };
    }
}
