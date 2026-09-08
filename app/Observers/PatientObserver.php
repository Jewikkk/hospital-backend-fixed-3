<?php

namespace App\Observers;

use App\Models\Patient;

class PatientObserver extends BaseAuditObserver
{
    protected function module(): string
    {
        return 'EMR';
    }

    protected function describe(object $model): string
    {
        /** @var Patient $model */
        return "patient {$model->patient_no}";
    }

    protected function context(object $model): array
    {
        /** @var Patient $model */
        return ['id' => $model->getKey(), 'patient_no' => $model->patient_no];
    }
}
