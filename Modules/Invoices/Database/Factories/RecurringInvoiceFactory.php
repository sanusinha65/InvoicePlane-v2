<?php

namespace Modules\Invoices\Database\Factories;

use Modules\Core\Database\Factories\AbstractFactory;
use Modules\Invoices\Enums\RecurringFrequency;
use Modules\Invoices\Models\Invoice;
use Modules\Invoices\Models\RecurringInvoice;

/**
 * @extends AbstractFactory<RecurringInvoice>
 */
class RecurringInvoiceFactory extends AbstractFactory
{
    protected $model = RecurringInvoice::class;

    public function definition(): array
    {
        $startAt = $this->faker->dateTimeBetween('-1 month', '+1 month');

        return [
            'invoice_id'        => Invoice::factory(),
            'frequency'         => $this->faker->randomElement(RecurringFrequency::cases())->value,
            'start_at'          => $startAt->format('Y-m-d'),
            'next_recurring_at' => $startAt->format('Y-m-d'),
            'end_at'            => $this->faker->optional(0.5)->dateTimeBetween('+2 months', '+1 year')?->format('Y-m-d'),
        ];
    }
}
