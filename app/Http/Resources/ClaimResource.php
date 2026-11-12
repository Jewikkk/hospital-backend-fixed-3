<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClaimResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'claim_no' => $this->claim_no,
            'patient' => new PatientResource($this->whenLoaded('patient')),
            'insurance_provider' => $this->insurance_provider,
            'insurance_provider_id' => $this->insurance_provider_id,
            'insurance_package_id' => $this->insurance_package_id,
            'insurance_package' => $this->whenLoaded('insurancePackage', fn () => $this->insurancePackage?->name),
            'primary_care_program' => $this->primary_care_program,
            'date_filed' => $this->date_filed?->toDateString(),
            'claim_type' => $this->claim_type,
            'amount_claimed' => (float) $this->amount_claimed,
            'amount_approved' => (float) $this->amount_approved,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
        ];
    }
}
