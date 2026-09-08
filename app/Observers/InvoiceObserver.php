<?php

namespace App\Observers;

use App\Models\Invoice;

class InvoiceObserver extends BaseAuditObserver
{
    protected function module(): string
    {
        return 'Billing';
    }

    protected function describe(object $model): string
    {
        /** @var Invoice $model */
        return "invoice {$model->invoice_no}";
    }

    protected function context(object $model): array
    {
        /** @var Invoice $model */
        return ['id' => $model->getKey(), 'invoice_no' => $model->invoice_no, 'patient_id' => $model->patient_id];
    }
}
