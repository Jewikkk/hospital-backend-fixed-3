<?php

namespace App\Observers;

use App\Models\Claim;

class ClaimObserver extends BaseAuditObserver
{
    protected function module(): string
    {
        return 'Claims';
    }

    protected function describe(object $model): string
    {
        /** @var Claim $model */
        return "claim {$model->claim_no}";
    }

    protected function context(object $model): array
    {
        /** @var Claim $model */
        return ['id' => $model->getKey(), 'claim_no' => $model->claim_no, 'patient_id' => $model->patient_id];
    }
}
